import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  Injector,
  afterNextRender,
  ElementRef,
  OnInit,
  computed,
  inject,
  signal,
  viewChild,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { forkJoin, map, switchMap } from 'rxjs';

import { Product, ProductsApi } from '../catalog/products-api';
import { Location, LocationsApi } from '../warehouse/locations-api';
import { Warehouse, WarehousesApi } from '../warehouse/warehouses-api';
import { Purchase, PurchaseInput, PurchaseLine, PurchasesApi } from './purchases-api';

/** One line of the count: what was scanned or typed, kept as the draft will store it. */
interface Row {
  /** The id of the line on the draft; null until the draft has saved it. */
  id: number | null;
  product: Pick<Product, 'id' | 'code' | 'name'>;
  packaging: { id: number; name: string; factor: number } | null;
  quantity: number;
  expected: number | null;
  unitCost: number;
  batch: string;
  expiry: string;
  tracksExpiry: boolean;
  locationId: number;
  /** Kept as the draft had it, so saving the count does not change them. */
  percent: number | null;
}

/**
 * Receives a container on a draft purchase by scanning (ATB-5.6). The cursor stays in the scan
 * field: each scan adds one of the scanned packaging to its line, or creates the line, and the
 * quantity of the last scan can be typed over. An unknown code can be linked to a product without
 * losing the count. Every change is saved on the draft as it happens, so a long container can be
 * received over several sessions. Expected quantities (from the supplier's invoice) are compared
 * with what arrived and the differences are marked.
 */
@Component({
  selector: 'app-purchase-receive-page',
  imports: [FormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './purchase-receive-page.html',
  styleUrl: './purchase-receive-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PurchaseReceivePage implements OnInit {
  private readonly purchases = inject(PurchasesApi);
  private readonly productsApi = inject(ProductsApi);
  private readonly locationsApi = inject(LocationsApi);
  private readonly warehousesApi = inject(WarehousesApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly injector = inject(Injector);
  private readonly params = inject(ActivatedRoute).snapshot.paramMap;
  private readonly scanField = viewChild<ElementRef<HTMLInputElement>>('scanInput');

  protected readonly projectId = Number(this.params.get('id'));
  protected readonly purchaseId = Number(this.params.get('purchaseId'));
  protected readonly formLink = ['/projects', this.projectId, 'purchases', this.purchaseId];
  protected readonly newProductLink = ['/projects', this.projectId, 'products', 'new'];

  protected readonly purchase = signal<Purchase | null>(null);
  protected readonly rows = signal<Row[]>([]);
  protected readonly products = signal<Product[]>([]);
  protected readonly loaded = signal(false);
  protected readonly failed = signal(false);
  /** The line the last scan went to, whose quantity can be typed over. */
  protected readonly last = signal<Row | null>(null);
  /** A code nothing has, waiting to be linked. */
  protected readonly unknown = signal<string | null>(null);
  protected readonly linkProduct = signal<number | null>(null);
  protected readonly linkPackagings = signal<Product['packagings']>([]);
  protected readonly linkPackaging = signal<number | null>(null);
  protected readonly message = signal<string | null>(null);
  protected readonly saving = signal(false);
  protected readonly savedAt = signal(false);
  protected readonly error = signal<string | null>(null);

  /** Lines where what arrived is not what the invoice says. */
  protected readonly differences = computed(
    () => this.rows().filter((row) => this.differs(row)).length,
  );

  private warehouses: Warehouse[] = [];
  private locations: Location[] = [];
  /** Products already read in full, by id, for their packagings and expiry rule. */
  private readonly known = new Map<number, Product>();
  private pending = false;

  ngOnInit(): void {
    forkJoin({
      purchase: this.purchases.get(this.projectId, this.purchaseId),
      products: this.productsApi.list(this.projectId, { status: 'active', per_page: 100 }),
      locations: this.locationsApi.list(this.projectId),
      warehouses: this.warehousesApi.list(this.projectId),
    })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: ({ purchase, products, locations, warehouses }) => {
          this.locations = locations;
          this.warehouses = warehouses;
          this.products.set(products.data);
          this.purchase.set(purchase);
          this.rows.set((purchase.lines ?? []).map((line) => this.fromLine(line, products.data)));
          this.loaded.set(true);
          this.focusScan();
        },
        error: () => this.failed.set(true),
      });
  }

  /** True when the purchase can no longer be changed (confirmed, voided, not yours). */
  protected readOnly(): boolean {
    const current = this.purchase();
    return current === null || !current.editable;
  }

  /** The scanner sends the code followed by Enter; a person typing does the same. */
  protected scan(input: HTMLInputElement): void {
    const code = input.value.trim();
    input.value = '';
    if (code === '' || this.readOnly()) return;
    this.message.set(null);
    this.unknown.set(null);

    this.productsApi
      .lookupBarcode(this.projectId, code)
      .pipe(
        // The lookup names the product and packaging; the product itself says if it tracks expiry.
        switchMap((match) =>
          this.productsApi
            .get(this.projectId, match.product.id)
            .pipe(map((product) => ({ match, product }))),
        ),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe({
        next: ({ match, product }) => {
          this.known.set(product.id, product);
          this.add(product, match.packaging, product.tracks_expiry);
        },
        error: (err: HttpErrorResponse) => {
          if (err.status === 404) this.unknown.set(code);
          else this.error.set(this.transloco.translate('purchases.receive.scanError'));
          this.focusScan();
        },
      });
  }

  /** Adds one of the packaging to its line, or creates the line. */
  private add(
    product: Pick<Product, 'id' | 'code' | 'name'>,
    packaging: { id: number; name: string; factor: number | string } | null,
    tracksExpiry: boolean,
  ): void {
    const rows = this.rows();
    const existing = rows.find(
      (r) => r.product.id === product.id && (r.packaging?.id ?? null) === (packaging?.id ?? null),
    );
    let row: Row;
    if (existing) {
      row = existing;
      row.quantity = Math.round((row.quantity + 1) * 1000) / 1000;
      this.rows.set([...rows]);
    } else {
      row = {
        id: null,
        product,
        packaging: packaging && {
          id: packaging.id,
          name: packaging.name,
          factor: Number(packaging.factor),
        },
        quantity: 1,
        expected: null,
        unitCost: rows.find((r) => r.product.id === product.id)?.unitCost ?? 0,
        batch: '',
        expiry: '',
        tracksExpiry,
        locationId: this.defaultLocation(),
        percent: null,
      };
      this.rows.set([...rows, row]);
    }
    this.last.set(row);
    this.queueSave();
    this.focusScan();
  }

  /** Links the unknown code to the chosen product and packaging, then counts it. */
  protected link(): void {
    const code = this.unknown();
    const productId = this.linkProduct();
    if (code === null || productId === null) return;
    const packagingId = this.linkPackaging();

    this.productsApi
      .addBarcode(this.projectId, productId, code, packagingId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          const product =
            this.known.get(productId) ?? this.products().find((p) => p.id === productId)!;
          const packaging = this.linkPackagings()?.find((p) => p.id === packagingId) ?? null;
          this.add(product, packaging, this.known.get(productId)?.tracks_expiry ?? false);
          this.unknown.set(null);
          this.linkProduct.set(null);
          this.linkPackaging.set(null);
        },
        error: (err: HttpErrorResponse) =>
          this.error.set(
            (err.error as { message?: string } | null)?.message ??
              this.transloco.translate('purchases.receive.linkError'),
          ),
      });
  }

  protected cancelLink(): void {
    this.unknown.set(null);
    this.focusScan();
  }

  /** Picking the product of an unknown code loads how it can be packed. */
  protected productPicked(id: number | null): void {
    this.linkProduct.set(id);
    this.linkPackaging.set(null);
    this.linkPackagings.set([]);
    if (id === null) return;
    this.productsApi
      .get(this.projectId, id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((product) => {
        this.known.set(product.id, product);
        this.linkPackagings.set(product.packagings ?? []);
      });
  }

  /** A quantity, batch or expiry was typed: keep the count and save it. */
  protected edited(): void {
    this.rows.set([...this.rows()]);
    this.queueSave();
  }

  protected differs(row: Row): boolean {
    return row.expected !== null && row.expected !== row.quantity;
  }

  protected remove(row: Row): void {
    this.rows.set(this.rows().filter((r) => r !== row));
    if (this.last() === row) this.last.set(null);
    this.queueSave();
    this.focusScan();
  }

  /** Saves the count on the draft; a change made while saving is saved right after. */
  private queueSave(): void {
    if (this.saving()) {
      this.pending = true;
      return;
    }
    const current = this.purchase();
    if (current === null) return;
    this.saving.set(true);
    this.savedAt.set(false);
    this.error.set(null);

    this.purchases
      .update(this.projectId, this.purchaseId, this.input(current))
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (saved) => {
          this.purchase.set(saved);
          // The server numbers the new lines; give each row its id, in the order sent.
          const rows = this.rows();
          (saved.lines ?? []).forEach((line, i) => {
            if (rows[i] && rows[i].id === null) rows[i].id = line.id;
          });
          this.saving.set(false);
          this.savedAt.set(true);
          if (this.pending) {
            this.pending = false;
            this.queueSave();
          }
        },
        error: (err: HttpErrorResponse) => {
          this.saving.set(false);
          this.pending = false;
          const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
          this.error.set(
            Object.values(body?.errors ?? {})[0]?.[0] ??
              body?.message ??
              this.transloco.translate('purchases.error'),
          );
        },
      });
  }

  /** The whole draft as it stands, with the count as the lines: the header and expenses are kept. */
  private input(purchase: Purchase): PurchaseInput {
    return {
      purchase_date: purchase.purchase_date,
      supplier_id: purchase.supplier.id,
      supplier_invoice: purchase.supplier_invoice,
      kind: purchase.kind,
      payment_terms: purchase.payment_terms,
      origin: purchase.origin,
      currency: purchase.currency,
      proration_method: purchase.proration_method,
      lines: this.rows().map((row) => ({
        ...(row.id === null ? {} : { id: row.id }),
        product_id: row.product.id,
        packaging_id: row.packaging?.id ?? null,
        quantity: row.quantity,
        expected_quantity: row.expected,
        unit_cost: row.unitCost,
        batch_number: row.batch.trim() || null,
        expiry_date: row.expiry || null,
        location_id: row.locationId,
        ...(purchase.proration_method === 'manual' ? { proration_percent: row.percent } : {}),
      })),
      expenses: (purchase.expenses ?? []).map((expense) => ({
        id: expense.id,
        expense_category_id: expense.category.id,
        description: expense.description,
        supplier_id: expense.supplier?.id ?? null,
        currency: expense.currency,
        amount: Number(expense.amount),
      })),
    };
  }

  private fromLine(line: PurchaseLine, products: Product[]): Row {
    return {
      id: line.id,
      product: line.product,
      packaging: line.packaging && { ...line.packaging, factor: Number(line.packaging.factor) },
      quantity: Number(line.quantity),
      expected: line.expected_quantity === null ? null : Number(line.expected_quantity),
      unitCost: Number(line.unit_cost),
      batch: line.batch_number ?? '',
      expiry: line.expiry_date ?? '',
      tracksExpiry: products.find((p) => p.id === line.product.id)?.tracks_expiry ?? false,
      locationId: line.location.id,
      percent: line.proration_percent === null ? null : Number(line.proration_percent),
    };
  }

  /** The general location of the warehouse the member works in. */
  private defaultLocation(): number {
    const mine = this.warehouses.find((w) => w.is_mine) ?? this.warehouses[0];
    const general = this.locations.find((l) => l.warehouse_id === mine?.id && l.is_default);
    return general?.id ?? this.locations[0]?.id ?? 0;
  }

  private focusScan(): void {
    // After the screen has drawn, so the field exists when the draft has just loaded.
    afterNextRender(() => this.scanField()?.nativeElement.focus(), { injector: this.injector });
  }
}
