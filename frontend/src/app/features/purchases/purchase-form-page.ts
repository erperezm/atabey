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
import { Product, ProductsApi } from '../catalog/products-api';
import { Supplier, SuppliersApi } from '../parties/suppliers-api';
import { Location, LocationsApi } from '../warehouse/locations-api';
import { Warehouse, WarehousesApi } from '../warehouse/warehouses-api';
import {
  PaymentTerms,
  Purchase,
  PurchaseInput,
  PurchaseKind,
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
  unit_cost: FormControl<number | null>;
  batch_number: FormControl<string>;
  expiry_date: FormControl<string>;
  location_id: FormControl<number | null>;
}>;

/**
 * Creates or edits a purchase draft (ATB-5.1): the header and as many lines as arrived. A line
 * says what came (product and how it was packed), how much and at what cost, its batch and expiry,
 * and the location it goes to; new lines go to the general location of the warehouse the member
 * works in. A draft leaves inventory alone. The server checks everything again and answers the
 * reason when it refuses.
 */
@Component({
  selector: 'app-purchase-form-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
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
  private readonly notifier = inject(Notifier);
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
  protected readonly suppliers = signal<Supplier[]>([]);
  protected readonly products = signal<Product[]>([]);
  protected readonly locations = signal<Location[]>([]);
  protected readonly warehouses = signal<Warehouse[]>([]);
  /** Products whose packagings were loaded, by id: the list leaves them out. */
  protected readonly details = signal<Record<number, Product>>({});
  protected readonly loaded = signal(false);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** Messages of the server by field (`lines.0.quantity`…), plus `_` for a failure without one. */
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly listLink = ['/projects', this.projectId, 'purchases'];

  protected readonly lines = this.fb.array<LineGroup>([]);
  protected readonly form = this.fb.group({
    purchase_date: [today(), Validators.required],
    supplier_id: [null as number | null, Validators.required],
    supplier_invoice: ['', Validators.maxLength(40)],
    kind: ['batch' as PurchaseKind],
    payment_terms: ['cash' as PaymentTerms],
    origin: ['', Validators.maxLength(80)],
    currency: ['DOP' as 'DOP' | 'USD'],
    lines: this.lines,
  });

  ngOnInit(): void {
    const purchase$: Observable<Purchase | null> =
      this.purchaseId === null ? of(null) : this.purchases.get(this.projectId, this.purchaseId);

    forkJoin({
      suppliers: this.suppliersApi.list(this.projectId, { status: 'active', per_page: 100 }),
      products: this.productsApi.list(this.projectId, { status: 'active', per_page: 100 }),
      locations: this.locationsApi.list(this.projectId),
      warehouses: this.warehousesApi.list(this.projectId),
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
        next: ({ suppliers, products, locations, warehouses, purchase, details }) => {
          this.suppliers.set(suppliers.data);
          this.products.set(products.data);
          this.locations.set(locations);
          this.warehouses.set(warehouses);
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
    return current !== null && !current.editable;
  }

  /** Adds an empty line that goes to the general location of the member's warehouse. */
  protected addLine(): void {
    this.lines.push(this.newLine());
  }

  protected removeLine(index: number): void {
    this.lines.removeAt(index);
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

  protected total(): number {
    return this.lines.controls.reduce((sum, line) => sum + this.lineTotal(line), 0);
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
      lines: value.lines.map((line) => ({
        ...(line.id === null ? {} : { id: line.id }),
        product_id: line.product_id as number,
        packaging_id: line.packaging_id,
        quantity: line.quantity as number,
        unit_cost: line.unit_cost as number,
        batch_number: line.batch_number.trim() || null,
        expiry_date: line.expiry_date || null,
        location_id: line.location_id as number,
      })),
    };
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

  private newLine(from?: PurchaseLine): LineGroup {
    return this.fb.group({
      id: [from?.id ?? (null as number | null)],
      product_id: [from?.product.id ?? (null as number | null), Validators.required],
      packaging_id: [from?.packaging?.id ?? (null as number | null)],
      quantity: [
        from ? Number(from.quantity) : (null as number | null),
        [Validators.required, Validators.min(0.001)],
      ],
      unit_cost: [
        from ? Number(from.unit_cost) : (null as number | null),
        [Validators.required, Validators.min(0)],
      ],
      batch_number: [from?.batch_number ?? '', Validators.maxLength(60)],
      expiry_date: [from?.expiry_date ?? ''],
      location_id: [from?.location.id ?? this.defaultLocation(), Validators.required],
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
    });
    for (const line of purchase.lines ?? []) this.lines.push(this.newLine(line));
    if (!purchase.editable) this.form.disable();
  }
}
