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
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { forkJoin, of } from 'rxjs';

import { CanDirective } from '../../core/projects/can.directive';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Notifier } from '../../core/notifications/notifier';
import { CategoriesApi, Category } from './categories-api';
import { BarcodesPanel } from './barcodes-panel';
import { PackagingsPanel } from './packagings-panel';
import { PriceChange, Product, ProductInput, ProductPricing, ProductsApi } from './products-api';
import { Unit, UnitsApi } from './units-api';

/**
 * Creates or edits a product (ATB-3.3). The same form serves both: with a `productId` in the
 * address it loads that product. Category and unit come from the project's own lists.
 */
@Component({
  selector: 'app-product-form-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
    PackagingsPanel,
    BarcodesPanel,
  ],
  templateUrl: './product-form-page.html',
  styleUrl: './product-form-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProductFormPage implements OnInit {
  private readonly products = inject(ProductsApi);
  private readonly categoriesApi = inject(CategoriesApi);
  private readonly unitsApi = inject(UnitsApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly router = inject(Router);
  private readonly permissions = inject(ProjectPermissions);
  private readonly destroyRef = inject(DestroyRef);
  private readonly params = inject(ActivatedRoute).snapshot.paramMap;

  protected readonly projectId = Number(this.params.get('id'));
  /** The product being edited; null when creating. */
  protected readonly productId = this.params.get('productId')
    ? Number(this.params.get('productId'))
    : null;
  /** The product being edited, once loaded. */
  protected readonly product = signal<Product | null>(null);
  protected readonly categories = signal<Category[]>([]);
  protected readonly units = signal<Unit[]>([]);
  protected readonly loaded = signal(false);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** Messages of the server by field, plus `_` for a failure without a field. */
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly listLink = ['/projects', this.projectId, 'products'];
  /** The photo of the product being edited, as an address, or null without one. */
  protected readonly photoSrc = signal<string | null>(null);
  protected readonly photoBusy = signal(false);
  protected readonly photoError = signal<string | null>(null);
  /** Costs, suggested price and profit (ATB-6.1 to 6.3); only for those who may see costs. */
  protected readonly pricing = signal<ProductPricing | null>(null);
  /** The changes of the sale price (ATB-6.4); only for those who may read the audit log. */
  protected readonly priceHistory = signal<PriceChange[]>([]);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    code: ['', [Validators.required, Validators.maxLength(40), Validators.pattern(/^\S+$/)]],
    name: ['', [Validators.required, Validators.maxLength(160)]],
    category_id: [null as number | null, Validators.required],
    unit_id: [null as number | null, Validators.required],
    weight_per_unit: [null as number | null, Validators.min(0)],
    min_stock: [0, [Validators.required, Validators.min(0)]],
    profit_percent: [null as number | null, [Validators.min(0), Validators.max(1000)]],
    sale_price: [null as number | null, Validators.min(0)],
    itbis_applies: [true],
    tracks_expiry: [false],
    active: [true],
  });

  ngOnInit(): void {
    forkJoin({
      categories: this.categoriesApi.list(this.projectId),
      units: this.unitsApi.list(this.projectId),
      product:
        this.productId === null ? of(null) : this.products.get(this.projectId, this.productId),
    })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: ({ categories, units, product }) => {
          this.categories.set(categories);
          this.units.set(units);
          if (product) {
            this.fill(product);
            this.loadPricing();
            this.loadHistory(product.id);
          }
          this.loaded.set(true);
        },
        error: () => this.failed.set(true),
      });
  }

  protected save(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.errors.set({});

    const value = this.form.getRawValue();
    const input: ProductInput = {
      ...value,
      code: value.code.trim(),
      name: value.name.trim(),
      category_id: value.category_id as number,
      unit_id: value.unit_id as number,
    };
    const request =
      this.productId === null
        ? this.products.create(this.projectId, input)
        : this.products.update(this.projectId, this.productId, input);

    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.notifier.success(this.transloco.translate('products.saved'));
        void this.router.navigate(this.listLink);
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const fields = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
        const first = Object.fromEntries(
          Object.entries(fields ?? {}).map(([field, messages]) => [field, messages[0]]),
        );
        this.errors.set(
          err.status === 422 && Object.keys(first).length > 0
            ? first
            : { _: this.transloco.translate('products.error') },
        );
      },
    });
  }

  /**
   * Reads the product again after its packagings changed: the barcodes of a removed packaging
   * are gone on the server, and the barcode panel offers the current packagings.
   */
  protected refreshProduct(): void {
    if (this.productId === null) return;
    this.products
      .get(this.projectId, this.productId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((product) => this.product.set(product));
  }

  /** Shows the profit of the price typed in the form, before it is saved. */
  protected tryPrice(): void {
    this.loadPricing(this.form.controls.sale_price.value);
  }

  /** Puts the suggested price in the form so it can be saved with the product. */
  protected useSuggested(): void {
    const suggested = this.pricing()?.suggested;
    if (!suggested) return;
    this.form.controls.sale_price.setValue(Number(suggested.published));
    this.form.controls.sale_price.markAsDirty();
    this.loadPricing(Number(suggested.published));
  }

  private loadHistory(productId: number): void {
    if (!this.permissions.can('audit.view')) return;
    this.products
      .priceHistory(this.projectId, productId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (r) => this.priceHistory.set(r.data) });
  }

  private loadPricing(price?: number | null): void {
    if (this.productId === null || !this.permissions.can('cost.view')) return;
    this.products
      .pricing(this.projectId, this.productId, price)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((pricing) => this.pricing.set(pricing));
  }

  /** Sends the chosen picture; the server scales it down and answers with the new version. */
  protected uploadPhoto(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file || this.productId === null || this.photoBusy()) return;

    this.photoBusy.set(true);
    this.photoError.set(null);
    this.products
      .uploadPhoto(this.projectId, this.productId, file)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (product) => {
          this.photoBusy.set(false);
          input.value = '';
          this.product.set(product);
          this.photoSrc.set(this.products.photoUrl(this.projectId, product));
        },
        error: (err: HttpErrorResponse) => {
          this.photoBusy.set(false);
          input.value = '';
          const reason = (err.error as { errors?: Record<string, string[]> } | null)?.errors?.[
            'photo'
          ]?.[0];
          this.photoError.set(
            (err.status === 422 ? reason : undefined) ??
              this.transloco.translate('products.photoError'),
          );
        },
      });
  }

  protected removePhoto(): void {
    if (this.productId === null || this.photoBusy()) return;
    this.photoBusy.set(true);
    this.photoError.set(null);
    this.products
      .removePhoto(this.projectId, this.productId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.photoBusy.set(false);
          this.photoSrc.set(null);
        },
        error: () => {
          this.photoBusy.set(false);
          this.photoError.set(this.transloco.translate('products.photoError'));
        },
      });
  }

  private fill(product: Product): void {
    this.photoSrc.set(this.products.photoUrl(this.projectId, product));
    this.form.setValue({
      code: product.code,
      name: product.name,
      category_id: product.category.id,
      unit_id: product.unit.id,
      weight_per_unit: product.weight_per_unit === null ? null : Number(product.weight_per_unit),
      min_stock: Number(product.min_stock),
      profit_percent: product.profit_percent === null ? null : Number(product.profit_percent),
      sale_price: product.sale_price === null ? null : Number(product.sale_price),
      itbis_applies: product.itbis_applies,
      tracks_expiry: product.tracks_expiry,
      active: product.active,
    });
  }
}
