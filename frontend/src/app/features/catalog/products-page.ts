import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';

import { CanDirective } from '../../core/projects/can.directive';
import { Product, ProductsApi } from './products-api';

/**
 * The products of a project (ATB-3.3). Everyone reads the list; adding, editing and deleting
 * show only to roles that may. Search, filters and paging arrive with ATB-3.4.
 */
@Component({
  selector: 'app-products-page',
  imports: [RouterLink, TranslocoPipe, ButtonModule, CanDirective],
  templateUrl: './products-page.html',
  styleUrl: './products-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ProductsPage implements OnInit {
  private readonly api = inject(ProductsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly products = signal<Product[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The product asking to be deleted. */
  protected readonly deleting = signal<number | null>(null);
  protected readonly homeLink = ['/projects', this.projectId];

  ngOnInit(): void {
    this.reload();
  }

  protected remove(product: Product): void {
    this.error.set(null);
    this.api
      .remove(this.projectId, product.id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.deleting.set(null);
          this.reload();
        },
        error: () => this.error.set(this.transloco.translate('products.deleteError')),
      });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (products) => this.products.set(products),
        error: () => this.failed.set(true),
      });
  }
}
