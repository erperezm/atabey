import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import {
  FormBuilder,
  FormControl,
  FormGroup,
  ReactiveFormsModule,
  Validators,
} from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { Observable, forkJoin, of, switchMap } from 'rxjs';

import { Notifier } from '../../core/notifications/notifier';
import { CanDirective } from '../../core/projects/can.directive';
import { VoidPanel } from '../../core/ui/void-panel';
import { ExchangeRateStatus } from '../../core/projects/exchange-rate-status';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Product, ProductsApi } from '../catalog/products-api';
import { ExpenseCategoriesApi, ExpenseCategory } from '../expenses/expense-categories-api';
import { Supplier, SuppliersApi } from '../parties/suppliers-api';
import { Location, LocationsApi } from '../warehouse/locations-api';
import { Warehouse, WarehousesApi } from '../warehouse/warehouses-api';
import {
  PaymentTerms,
  Purchase,
  PurchaseInput,
  PurchaseExpense,
  PurchaseKind,
  ProrationMethod,
  PurchaseLine,
  PurchasesApi,
} from './purchases-api';

/** Today as `YYYY-MM-DD` in the browser's own calendar, the default date of a new purchase. */
const today = (): string => {
  const now = new Date();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  return `${now.getFullYear()}-${month}-${day}`;
};

/** The form of one line. */
type LineGroup = FormGroup<{
  id: FormControl<number | null>;
  product_id: FormControl<number | null>;
  packaging_id: FormControl<number | null>;
  quantity: FormControl<number | null>;
  expected_quantity: FormControl<number | null>;
  unit_cost: FormControl<number | null>;
  batch_number: FormControl<string>;
  expiry_date: FormControl<string>;
  location_id: FormControl<number | null>;
  proration_percent: FormControl<number | null>;
}>;

/** The form of one expense of the purchase (freight, customs…). */
type ExpenseGroup = FormGroup<{
  id: FormControl<number | null>;
  expense_category_id: FormControl<number | null>;
  description: FormControl<string>;
  supplier_id: FormControl<number | null>;
  currency: FormControl<'DOP' | 'USD'>;
  amount: FormControl<number | null>;
}>;

/**
 * Creates or edits a purchase draft (ATB-5.1): the header and as many lines as arrived. A line
 * says what came (product and how it was packed), how much and at what cost, its batch and expiry,
 * and the location it goes to; new lines go to the general location of the warehouse the member
 * works in. Costs that come with it (freight, customs) go in as expenses, each in its own currency.
 * A draft leaves inventory alone. The server checks everything again and answers the
 * reason when it refuses.
 */
@Component({
  selector: 'app-purchase-form-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
    VoidPanel,
  ],
  templateUrl: './purchase-form-page.html',
  styleUrl: './purchase-form-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PurchaseFormPage implements OnInit {
  private readonly purchases = inject(PurchasesApi);
  private readonly suppliersApi = inject(SuppliersApi);
  private readonly productsApi = inject(ProductsApi);
  private readonly locationsApi = inject(LocationsApi);
  private readonly warehousesApi = inject(WarehousesApi);
  private readonly categoriesApi = inject(ExpenseCategoriesApi);
  private readonly notifier = inject(Notifier);
  private readonly dayRate = inject(ExchangeRateStatus);
  private readonly permissions = inject(ProjectPermissions);
  private readonly transloco = inject(TranslocoService);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);
  private readonly fb = inject(FormBuilder).nonNullable;
  private readonly params = inject(ActivatedRoute).snapshot.paramMap;

  protected readonly projectId = Number(this.params.get('id'));
  /** The purchase being edited; null when creating. */
  protected readonly purchaseId = this.params.get('purchaseId')
    ? Number(this.params.get('purchaseId'))
    : null;
  protected readonly purchase = signal<Purchase | null>(null);
  /** An admin is correcting a confirmed purchase: the form is open again and asks for a reason. */
  protected readonly correcting = signal(false);
  protected readonly correctReason = signal('');
  protected readonly suppliers = signal<Supplier[]>([]);
  protected readonly products = signal<Product[]>([]);
  protected readonly locations = signal<Location[]>([]);
  protected readonly warehouses = signal<Warehouse[]>([]);
  protected readonly categories = signal<ExpenseCategory[]>([]);
  /** Products whose packagings were loaded, by id: the list leaves them out. */
  protected readonly details = signal<Record<number, Product>>({});
  protected readonly loaded = signal(false);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** Messages of the server by field (`lines.0.quantity`…), plus `_` for a failure without one. */
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly listLink = ['/projects', this.projectId, 'purchases'];

  protected readonly lines = this.fb.array<LineGroup>([]);
  protected readonly expenses = this.fb.array<ExpenseGroup>([]);
  protected readonly form = this.fb.group({
    purchase_date: [today(), Validators.required],
    supplier_id: [null as number | null, Validators.required],
    supplier_invoice: ['', Validators.maxLength(40)],
    kind: ['batch' as PurchaseKind],
    payment_terms: ['cash' as PaymentTerms],
    origin: ['', Validators.maxLength(80)],
    currency: ['DOP' as 'DOP' | 'USD'],
    /** Null means the default of the project. */
    proration_method: [null as ProrationMethod | null],
    /** Only an admin sees it: the rate of this document when it is not the rate of the day. */
    exchange_rate: [null as number | null, Validators.min(0.000001)],
    lines: this.lines,
    expenses: this.expenses,
  });

  ngOnInit(): void {
    const purchase$: Observable<Purchase | null> =
      this.purchaseId === null ? of(null) : this.purchases.get(this.projectId, this.purchaseId);

    forkJoin({
      suppliers: this.suppliersApi.list(this.projectId, { status: 'active', per_page: 100 }),
      products: this.productsApi.list(this.projectId, { status: 'active', per_page: 100 }),
      locations: this.locationsApi.list(this.projectId),
      warehouses: this.warehousesApi.list(this.projectId),
      categories: this.categoriesApi.list(this.projectId),
      purchase: purchase$,
    })
      .pipe(
        switchMap((loaded) => {
          // The packagings of every product already on the draft, so its lines can show them.
          const ids = [...new Set((loaded.purchase?.lines ?? []).map((l) => l.product.id))];
          const details = ids.map((id) => this.productsApi.get(this.projectId, id));
          return (details.length > 0 ? forkJoin(details) : of([] as Product[])).pipe(
            switchMap((products) => of({ ...loaded, details: products })),
          );
        }),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe({
        next: ({ suppliers, products, locations, warehouses, categories, purchase, details }) => {
          this.suppliers.set(suppliers.data);
          this.products.set(products.data);
          this.locations.set(locations);
          this.warehouses.set(warehouses);
          this.categories.set(categories);
          this.details.set(Object.fromEntries(details.map((p) => [p.id, p])));
          if (purchase) this.fill(purchase);
          else this.addLine();
          this.loaded.set(true);
        },
        error: () => this.failed.set(true),
      });
  }

  /** True when the purchase on screen can no longer be changed (confirmed, voided, not yours). */
  protected readOnly(): boolean {
    const current = this.purchase();
    return current !== null && !current.editable && !this.correcting();
  }

  /** Opens a confirmed purchase for correction (ATB-9.5). */
  protected startCorrection(): void {
    this.errors.set({});
    this.correctReason.set('');
    this.correcting.set(true);
    this.form.enable();
  }

  /** Closes the correction without saving and shows the purchase as it was. */
  protected cancelCorrection(): void {
    const current = this.purchase();
    this.correcting.set(false);
    if (current !== null) this.refill(current);
  }

  private refill(purchase: Purchase): void {
    this.lines.clear();
    this.expenses.clear();
    this.form.markAsPristine();
    this.fill(purchase);
  }

  /** Adds an empty line that goes to the general location of the member's warehouse. */
  protected addLine(): void {
    this.lines.push(this.newLine());
  }

  protected removeLine(index: number): void {
    this.lines.removeAt(index);
  }

  protected addExpense(): void {
    this.expenses.push(this.newExpense());
  }

  protected removeExpense(index: number): void {
    this.expenses.removeAt(index);
  }

  /** What the expenses add up to in pesos, at the rate of the day for the ones in dollars. */
  protected expensesTotal(): number {
    const day = this.dayRate.rate();
    return this.expenses.controls.reduce((sum, expense) => {
      const { amount, currency } = expense.getRawValue();
      const rate = currency === 'DOP' ? 1 : day === null ? null : Number(day);
      return sum + (rate === null ? 0 : Math.round((amount ?? 0) * rate * 100) / 100);
    }, 0);
  }

  /** Picking a product loads how it can be packed and clears a packaging that no longer fits. */
  protected productChanged(line: LineGroup): void {
    line.controls.packaging_id.setValue(null);
    const id = line.controls.product_id.value;
    if (id === null || this.details()[id]) return;
    this.productsApi
      .get(this.projectId, id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((product) => this.details.update((all) => ({ ...all, [product.id]: product })));
  }

  protected packagingsOf(line: LineGroup) {
    const id = line.controls.product_id.value;
    return id === null ? [] : (this.details()[id]?.packagings ?? []);
  }

  /** Whether the line's product needs an expiry date. */
  protected tracksExpiry(line: LineGroup): boolean {
    const id = line.controls.product_id.value;
    return this.products().find((p) => p.id === id)?.tracks_expiry ?? false;
  }

  /** `Warehouse / Location`, so the same name in two warehouses can be told apart. */
  protected locationLabel(location: Location): string {
    const warehouse = this.warehouses().find((w) => w.id === location.warehouse_id);
    return `${warehouse?.name ?? ''} / ${location.name}`;
  }

  /** The cost of a line in the document's currency, as the form stands (the server has the last word). */
  protected lineTotal(line: LineGroup): number {
    const { quantity, unit_cost } = line.getRawValue();
    return Math.round((quantity ?? 0) * (unit_cost ?? 0) * 100) / 100;
  }

  /** Whether the person may fix the rate of this document by hand. */
  protected canSetRate(): boolean {
    return this.permissions.can('exchange_rate.set');
  }

  /** The rate used to show pesos: the one typed, the one the draft has, or the rate of the day. */
  protected rate(): number | null {
    const typed = this.form.controls.exchange_rate.value;
    if (typed) return typed;
    const saved = this.purchase();
    if (saved && saved.currency === this.form.controls.currency.value) {
      return Number(saved.exchange_rate);
    }
    const today = this.dayRate.rate();
    return today === null ? null : Number(today);
  }

  /** An amount of the document in pesos, or null when it is in pesos already or no rate is known. */
  protected inPesos(amount: number): number | null {
    const rate = this.rate();
    if (this.form.controls.currency.value === 'DOP' || rate === null) return null;
    return Math.round(amount * rate * 100) / 100;
  }

  /** What the typed percentages add up to; the manual method needs exactly 100. */
  protected percentTotal(): number {
    return this.lines.controls.reduce(
      (sum, line) => sum + (line.controls.proration_percent.value ?? 0),
      0,
    );
  }

  protected total(): number {
    return this.lines.controls.reduce((sum, line) => sum + this.lineTotal(line), 0);
  }

  /** Voids the confirmed purchase: its goods leave the stock, the record stays. */
  protected voidIt(reason: string): void {
    if (this.purchaseId === null || this.busy()) return;
    this.busy.set(true);
    this.errors.set({});
    this.purchases
      .void(this.projectId, this.purchaseId, reason)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (purchase) => {
          this.busy.set(false);
          this.purchase.set(purchase);
          this.notifier.success(this.transloco.translate('purchases.voided'));
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string } | null;
          this.errors.set({ void: body?.message ?? this.transloco.translate('purchases.error') });
        },
      });
  }

  /** Confirms the draft as saved: the goods enter inventory at their final cost. */
  protected confirm(): void {
    if (this.purchaseId === null || this.busy() || this.readOnly() || this.form.dirty) return;
    this.busy.set(true);
    this.errors.set({});
    this.purchases
      .confirm(this.projectId, this.purchaseId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.notifier.success(this.transloco.translate('purchases.confirmed'));
          void this.router.navigate(this.listLink);
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string } | null;
          this.errors.set({ _: body?.message ?? this.transloco.translate('purchases.error') });
        },
      });
  }

  protected save(): void {
    if (this.form.invalid || this.busy() || this.readOnly()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.errors.set({});

    const value = this.form.getRawValue();
    const input: PurchaseInput = {
      purchase_date: value.purchase_date,
      supplier_id: value.supplier_id as number,
      supplier_invoice: value.supplier_invoice.trim() || null,
      kind: value.kind,
      payment_terms: value.payment_terms,
      origin: value.origin.trim() || null,
      currency: value.currency,
      proration_method: value.proration_method,
      ...(this.canSetRate() && value.currency === 'USD'
        ? { exchange_rate: value.exchange_rate }
        : {}),
      lines: value.lines.map((line) => ({
        ...(line.id === null ? {} : { id: line.id }),
        product_id: line.product_id as number,
        packaging_id: line.packaging_id,
        quantity: line.quantity as number,
        expected_quantity: line.expected_quantity,
        unit_cost: line.unit_cost as number,
        batch_number: line.batch_number.trim() || null,
        expiry_date: line.expiry_date || null,
        location_id: line.location_id as number,
        ...(value.proration_method === 'manual'
          ? { proration_percent: line.proration_percent }
          : {}),
      })),
      expenses: value.expenses.map((expense) => ({
        ...(expense.id === null ? {} : { id: expense.id }),
        expense_category_id: expense.expense_category_id as number,
        description: expense.description.trim(),
        supplier_id: expense.supplier_id,
        currency: expense.currency,
        amount: expense.amount as number,
      })),
    };
    if (this.correcting() && this.purchaseId !== null) {
      this.saveCorrection(this.purchaseId, input);
      return;
    }
    const request =
      this.purchaseId === null
        ? this.purchases.create(this.projectId, input)
        : this.purchases.update(this.projectId, this.purchaseId, input);

    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.notifier.success(this.transloco.translate('purchases.saved'));
        void this.router.navigate(this.listLink);
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
        const first = Object.fromEntries(
          Object.entries(body?.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
        );
        this.errors.set(
          err.status === 422 && Object.keys(first).length > 0
            ? first
            : { _: body?.message ?? this.transloco.translate('purchases.error') },
        );
      },
    });
  }

  /** Sends the corrected purchase with its reason; the goods are received again with the new data. */
  private saveCorrection(id: number, input: PurchaseInput): void {
    const reason = this.correctReason().trim();
    if (reason.length < 3) {
      this.busy.set(false);
      this.errors.set({ reason: this.transloco.translate('purchases.correctReasonRequired') });
      return;
    }
    this.purchases
      .correct(this.projectId, id, input, reason)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (purchase) => {
          this.busy.set(false);
          this.correcting.set(false);
          this.refill(purchase);
          this.notifier.success(this.transloco.translate('purchases.correctedDone'));
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
          const first = Object.fromEntries(
            Object.entries(body?.errors ?? {}).map(([field, messages]) => [field, messages[0]]),
          );
          this.errors.set(
            err.status === 422 && Object.keys(first).length > 0
              ? first
              : { _: body?.message ?? this.transloco.translate('purchases.error') },
          );
        },
      });
  }

  private newLine(from?: PurchaseLine): LineGroup {
    return this.fb.group({
      id: [from?.id ?? (null as number | null)],
      product_id: [from?.product.id ?? (null as number | null), Validators.required],
      packaging_id: [from?.packaging?.id ?? (null as number | null)],
      quantity: [
        from ? Number(from.quantity) : (null as number | null),
        // Zero is fine on a draft that is still being received (ATB-5.6).
        [Validators.required, Validators.min(0)],
      ],
      expected_quantity: [
        from?.expected_quantity != null ? Number(from.expected_quantity) : (null as number | null),
        Validators.min(0),
      ],
      unit_cost: [
        from ? Number(from.unit_cost) : (null as number | null),
        [Validators.required, Validators.min(0)],
      ],
      batch_number: [from?.batch_number ?? '', Validators.maxLength(60)],
      expiry_date: [from?.expiry_date ?? ''],
      location_id: [from?.location.id ?? this.defaultLocation(), Validators.required],
      proration_percent: [
        from?.proration_percent ? Number(from.proration_percent) : (null as number | null),
      ],
    });
  }

  private newExpense(from?: PurchaseExpense): ExpenseGroup {
    return this.fb.group({
      id: [from?.id ?? (null as number | null)],
      expense_category_id: [from?.category.id ?? (null as number | null), Validators.required],
      description: [from?.description ?? '', [Validators.required, Validators.maxLength(255)]],
      supplier_id: [from?.supplier?.id ?? (null as number | null)],
      currency: [from?.currency ?? ('DOP' as 'DOP' | 'USD')],
      amount: [
        from ? Number(from.amount) : (null as number | null),
        [Validators.required, Validators.min(0.01)],
      ],
    });
  }

  /** The general location of the warehouse the member works in. */
  private defaultLocation(): number | null {
    const mine = this.warehouses().find((w) => w.is_mine) ?? this.warehouses()[0];
    const general = this.locations().find((l) => l.warehouse_id === mine?.id && l.is_default);
    return general?.id ?? null;
  }

  private fill(purchase: Purchase): void {
    this.purchase.set(purchase);
    this.form.patchValue({
      purchase_date: purchase.purchase_date,
      supplier_id: purchase.supplier.id,
      supplier_invoice: purchase.supplier_invoice ?? '',
      kind: purchase.kind,
      payment_terms: purchase.payment_terms,
      origin: purchase.origin ?? '',
      currency: purchase.currency,
      proration_method: purchase.proration_method,
      exchange_rate: purchase.rate_overridden ? Number(purchase.exchange_rate) : null,
    });
    for (const line of purchase.lines ?? []) this.lines.push(this.newLine(line));
    for (const expense of purchase.expenses ?? []) this.expenses.push(this.newExpense(expense));
    if (!purchase.editable) this.form.disable();
  }
}
