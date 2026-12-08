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
import { TranslocoPipe } from '@jsverse/transloco';
import { InputTextModule } from 'primeng/inputtext';

import { CanDirective } from '../../core/projects/can.directive';
import { Warehouse, WarehousesApi } from '../warehouse/warehouses-api';
import { StockApi, StockDetail, StockPage as Page } from './stock-api';

/**
 * What there is (ATB-7.2): a summary per product with its total and the total in each warehouse,
 * narrowed to one warehouse on request; opening a product lists its batches with expiry and the
 * locations that hold them. Everyone in the project reads it.
 */
@Component({
  selector: 'app-stock-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, InputTextModule, CanDirective],
  templateUrl: './stock-page.html',
  styleUrl: './stock-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class StockPage implements OnInit {
  private readonly api = inject(StockApi);
  private readonly warehousesApi = inject(WarehousesApi);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly page = signal<Page | null>(null);
  protected readonly warehouses = signal<Warehouse[]>([]);
  protected readonly failed = signal(false);
  /** The product whose batches are open, with them. */
  protected readonly open = signal<StockDetail | null>(null);
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly filters = inject(FormBuilder).nonNullable.group({
    q: '',
    /** 0 means every warehouse. */
    warehouse_id: 0,
  });

  ngOnInit(): void {
    this.warehousesApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((warehouses) => this.warehouses.set(warehouses));
    this.load(1);
  }

  protected load(pageNumber: number): void {
    this.failed.set(false);
    this.open.set(null);
    const { q, warehouse_id } = this.filters.getRawValue();
    this.api
      .list(this.projectId, { q, warehouse_id, page: pageNumber })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.page.set(page),
        error: () => this.failed.set(true),
      });
  }

  /** Opens the batches of a product, or closes them when they are already open. */
  protected toggle(productId: number): void {
    if (this.open()?.product.id === productId) {
      this.open.set(null);
      return;
    }
    this.api
      .detail(this.projectId, productId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (detail) => this.open.set(detail),
        error: () => this.failed.set(true),
      });
  }
}
