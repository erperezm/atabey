import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { CanDirective } from '../../core/projects/can.directive';
import { CategoriesApi, Category } from './categories-api';
import { Product, ProductPage, ProductQuery, ProductsApi } from './products-api';

type SortColumn = NonNullable<ProductQuery['sort']>;

/**
 * The products of a project (ATB-3.3, ATB-3.4): search by code or name, filter by category and
 * status, sort by a column and move between pages. Adding, editing and deleting show only to
 * the roles that may; the server decides all of it again.
 */
@Component({
  selector: 'app-products-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
  ],
  templateUrl: './products-page.html',
  styleUrl: './products-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProductsPage implements OnInit {
  private readonly api = inject(ProductsApi);
  private readonly categoriesApi = inject(CategoriesApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly page = signal<ProductPage | null>(null);
  protected readonly categories = signal<Category[]>([]);
  protected readonly failed = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The product asking to be deleted. */
  protected readonly deleting = signal<number | null>(null);
  /** True when the list on screen is the result of a search or filter. */
  protected readonly filtered = signal(false);
  protected readonly sort = signal<SortColumn>('code');
  protected readonly direction = signal<'asc' | 'desc'>('asc');
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    q: '',
    category_id: null as number | null,
    status: '' as ProductQuery['status'],
  });

  ngOnInit(): void {
    this.categoriesApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((categories) => this.categories.set(categories));
    this.load(1);
  }

  /** Searches again from the first page, with whatever the filters say now. */
  protected search(): void {
    this.load(1);
  }

  protected clear(): void {
    this.filters.reset();
    this.load(1);
  }

  protected sortBy(column: SortColumn): void {
    if (this.sort() === column) {
      this.direction.set(this.direction() === 'asc' ? 'desc' : 'asc');
    } else {
      this.sort.set(column);
      this.direction.set('asc');
    }
    this.load(1);
  }

  /** The value for `aria-sort` of a column header. */
  protected ariaSort(column: SortColumn): 'ascending' | 'descending' | 'none' {
    if (this.sort() !== column) return 'none';
    return this.direction() === 'asc' ? 'ascending' : 'descending';
  }

  protected goTo(pageNumber: number): void {
    this.load(pageNumber);
  }

  protected photoUrl(product: Product): string | null {
    return this.api.photoUrl(this.projectId, product);
  }

  protected remove(product: Product): void {
    this.error.set(null);
    this.api
      .remove(this.projectId, product.id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.deleting.set(null);
          this.load(this.page()?.meta.current_page ?? 1);
        },
        error: () => this.error.set(this.transloco.translate('products.deleteError')),
      });
  }

  private load(pageNumber: number): void {
    this.failed.set(false);
    const { q, category_id, status } = this.filters.getRawValue();
    this.filtered.set(q.trim() !== '' || category_id !== null || !!status);
    this.api
      .list(this.projectId, {
        q,
        category_id,
        status,
        sort: this.sort(),
        direction: this.direction(),
        page: pageNumber,
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.page.set(page),
        error: () => this.failed.set(true),
      });
  }
}
