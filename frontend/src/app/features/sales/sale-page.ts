import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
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
import { InputTextModule } from 'primeng/inputtext';
import { EMPTY, Subject, catchError, debounceTime, of, switchMap, tap } from 'rxjs';

import { Notifier } from '../../core/notifications/notifier';
import { Packaging, Product, ProductsApi } from '../catalog/products-api';
import { PAYMENT_METHODS, PaymentMethod } from '../receivables/customer-payments-api';
import { Customer, CustomersApi } from '../parties/customers-api';
import { Sale, SaleLineInput, SalePreview, SalesApi } from './sales-api';

/** A line of the invoice being built: the product, maybe a packaging, and the typed quantity. */
interface Line {
  key: string;
  product: Product;
  packagingId: number | null;
  packagingName: string | null;
  quantity: string;
}

/**
 * Touch invoicing (ATB-13.1 to 13.6): large product cards that add one unit per tap, a search
 * that also reads barcodes, category tabs, an expandable summary and one button that processes
 * everything. Prices and totals come from the server, which works them out exactly as processing
 * does.
 */
@Component({
  selector: 'app-sale-page',
  imports: [FormsModule, RouterLink, TranslocoPipe, InputTextModule],
  templateUrl: './sale-page.html',
  styleUrl: './sale-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SalePage implements OnInit {
  private readonly productsApi = inject(ProductsApi);
  private readonly customersApi = inject(CustomersApi);
  private readonly salesApi = inject(SalesApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  private readonly grid = viewChild<ElementRef<HTMLElement>>('grid');

  protected readonly methods = PAYMENT_METHODS;
  protected readonly products = signal<Product[]>([]);
  protected readonly customers = signal<Customer[]>([]);
  protected readonly lines = signal<Line[]>([]);
  protected readonly preview = signal<SalePreview | null>(null);
  protected readonly query = signal('');
  protected readonly category = signal<number | null>(null);
  protected readonly customerId = signal<number | null>(null);
  protected readonly paymentType = signal<'cash' | 'credit'>('cash');
  protected readonly method = signal<PaymentMethod>('cash');
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly loadFailed = signal(false);
  /** The invoice just processed, so it can be printed. */
  protected readonly lastSale = signal<Sale | null>(null);
  /** The product just tapped after a search, so its card can be highlighted in the full grid. */
  protected readonly highlighted = signal<number | null>(null);

  /** The categories of the products, for the tabs. */
  protected readonly categories = computed(() => {
    const seen = new Map<number, string>();
    for (const product of this.products()) {
      seen.set(product.category.id, product.category.name);
    }
    return [...seen]
      .map(([id, name]) => ({ id, name }))
      .sort((a, b) => a.name.localeCompare(b.name));
  });

  /** Products matching the search (name or code) and the chosen tab. */
  protected readonly visible = computed(() => {
    const text = this.query().trim().toLowerCase();
    const category = this.category();
    return this.products().filter(
      (p) =>
        (category === null || p.category.id === category) &&
        (text === '' || p.name.toLowerCase().includes(text) || p.code.toLowerCase().includes(text)),
    );
  });

  protected readonly itemCount = computed(() =>
    this.lines().reduce((sum, line) => sum + Number(line.quantity || 0), 0),
  );

  private readonly reprice = new Subject<void>();
  private keyValue = crypto.randomUUID();

  ngOnInit(): void {
    this.loadProducts(1);
    this.customersApi
      .list(this.projectId, { status: 'active' })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((page) => this.customers.set(page.data));

    this.reprice
      .pipe(
        debounceTime(200),
        switchMap(() => {
          const lines = this.payload();
          if (lines.length === 0) {
            this.preview.set(null);
            return EMPTY;
          }
          return this.salesApi.preview(this.projectId, lines).pipe(
            tap(() => this.error.set(null)),
            catchError((err: HttpErrorResponse) => {
              this.preview.set(null);
              this.error.set(this.messageOf(err));
              return of(null);
            }),
          );
        }),
        takeUntilDestroyed(this.destroyRef),
      )
      .subscribe((preview) => {
        if (preview !== null) {
          this.preview.set(preview);
        }
      });
  }

  /** Active products, a page of 100 at a time, until all are here. */
  private loadProducts(page: number): void {
    this.productsApi
      .list(this.projectId, {
        status: 'active',
        per_page: 100,
        page,
        sort: 'name',
        with_packagings: true,
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (result) => {
          this.products.update((all) => [...all, ...result.data]);
          if (result.meta.current_page < result.meta.last_page) {
            this.loadProducts(page + 1);
          }
        },
        error: () => this.loadFailed.set(true),
      });
  }

  /** One tap adds one unit; the first tap after a search also brings back the full grid. */
  protected tap(product: Product): void {
    this.add(product, null, null);
    if (this.query() !== '') {
      this.query.set('');
      this.category.set(null);
      this.highlighted.set(product.id);
      // Wait for the full grid to render, then put the tapped card in view.
      setTimeout(() =>
        this.grid()
          ?.nativeElement.querySelector(`[data-product="${product.id}"]`)
          ?.scrollIntoView({ block: 'center' }),
      );
    }
  }

  /** A tap on a package (a box of 10) adds one package, priced as the project says. */
  protected tapPackaging(product: Product, packaging: Packaging): void {
    this.add(product, packaging.id, packaging.name);
  }

  /** How many of a package are on the invoice. */
  protected packagesOf(product: Product, packaging: Packaging): number {
    const line = this.lines().find(
      (l) => l.product.id === product.id && l.packagingId === packaging.id,
    );
    return line ? Number(line.quantity) : 0;
  }

  private add(product: Product, packagingId: number | null, packagingName: string | null): void {
    const key = `${product.id}:${packagingId ?? 0}`;
    this.lines.update((lines) => {
      const found = lines.find((l) => l.key === key);
      if (found) {
        return lines.map((l) =>
          l === found ? { ...l, quantity: String(Number(l.quantity) + 1) } : l,
        );
      }
      return [...lines, { key, product, packagingId, packagingName, quantity: '1' }];
    });
    this.reprice.next();
  }

  /** How much of a product is on the invoice, over every packaging. */
  protected quantityOf(product: Product): string | null {
    const lines = this.lines().filter((l) => l.product.id === product.id && l.packagingId === null);
    return lines.length === 0 ? null : lines[0].quantity;
  }

  protected setQuantity(key: string, value: string): void {
    const number = Number(value);
    this.lines.update((lines) =>
      number > 0
        ? lines.map((l) => (l.key === key ? { ...l, quantity: value } : l))
        : lines.filter((l) => l.key !== key),
    );
    this.reprice.next();
  }

  /** The card's own quantity box edits the line of the base unit. */
  protected setCardQuantity(product: Product, value: string): void {
    const line = this.lines().find((l) => l.product.id === product.id && l.packagingId === null);
    if (line) {
      this.setQuantity(line.key, value);
    }
  }

  protected remove(key: string): void {
    this.setQuantity(key, '0');
  }

  /** A scanner types the code and presses Enter: a barcode adds its product (or box) at once. */
  protected scanned(): void {
    const code = this.query().trim();
    if (code === '') {
      return;
    }
    this.productsApi
      .lookupBarcode(this.projectId, code)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (match) => {
          const product = this.products().find((p) => p.id === match.product.id);
          if (product) {
            this.add(product, match.packaging?.id ?? null, match.packaging?.name ?? null);
            this.query.set('');
            this.error.set(null);
          }
        },
        // Not a barcode: it was a name or code, and the grid is already filtered by it.
        error: () => undefined,
      });
  }

  protected linePrice(index: number): string | null {
    return this.preview()?.lines[index]?.total ?? null;
  }

  /** Customers are needed for credit; a cash sale may go without one. */
  protected readonly canProcess = computed(
    () =>
      this.lines().length > 0 &&
      !this.busy() &&
      (this.paymentType() === 'cash' || this.customerId() !== null),
  );

  protected process(): void {
    if (!this.canProcess()) {
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    this.salesApi
      .create(this.projectId, {
        idempotency_key: this.keyValue,
        customer_id: this.customerId(),
        payment_type: this.paymentType(),
        ...(this.paymentType() === 'cash' ? { payment_method: this.method() } : {}),
        lines: this.payload(),
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (sale) => {
          this.notifier.success(
            this.transloco.translate('sale.processed', {
              reference: sale.reference,
              total: sale.total,
            }),
          );
          for (const warning of sale.warnings ?? []) {
            this.notifier.error(warning);
          }
          this.lastSale.set(sale);
          this.reset();
        },
        // The key stays: if the answer was lost, pressing Process again cannot invoice twice.
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          this.error.set(this.messageOf(err));
        },
      });
  }

  /** A fresh invoice: nothing on it and a new key. */
  private reset(): void {
    this.lines.set([]);
    this.preview.set(null);
    this.customerId.set(null);
    this.paymentType.set('cash');
    this.method.set('cash');
    this.busy.set(false);
    this.keyValue = crypto.randomUUID();
  }

  private payload(): SaleLineInput[] {
    return this.lines().map((l) => ({
      product_id: l.product.id,
      packaging_id: l.packagingId,
      quantity: l.quantity,
    }));
  }

  private messageOf(err: HttpErrorResponse): string {
    const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
    const first = Object.values(body?.errors ?? {})[0]?.[0];
    return (
      (err.status === 422 ? first : undefined) ??
      (err.status === 409 ? body?.message : undefined) ??
      this.transloco.translate('sale.error')
    );
  }
}
