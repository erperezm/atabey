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
import { TranslocoPipe } from '@jsverse/transloco';

import { Warehouse, WarehousesApi } from '../warehouse/warehouses-api';
import { Kardex, StockApi } from './stock-api';

/**
 * The kardex of a product (ATB-7.7): every receipt and issue, newest first, with the balance after
 * each, to trace differences. It can follow one warehouse. Everyone who can see stock reads it.
 */
@Component({
  selector: 'app-stock-kardex-page',
  imports: [RouterLink, TranslocoPipe],
  templateUrl: './stock-kardex-page.html',
  styleUrl: './stock-kardex-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class StockKardexPage implements OnInit {
  private readonly api = inject(StockApi);
  private readonly warehousesApi = inject(WarehousesApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly route = inject(ActivatedRoute).snapshot.paramMap;
  protected readonly projectId = Number(this.route.get('id'));
  private readonly productId = Number(this.route.get('productId'));

  protected readonly kardex = signal<Kardex | null>(null);
  protected readonly warehouses = signal<Warehouse[]>([]);
  protected readonly warehouseId = signal<number | null>(null);
  protected readonly failed = signal(false);
  protected readonly stockLink = ['/projects', this.projectId, 'stock'];

  ngOnInit(): void {
    this.warehousesApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((warehouses) => this.warehouses.set(warehouses));
    this.load(1);
  }

  protected pick(value: string): void {
    this.warehouseId.set(value === '' ? null : Number(value));
    this.load(1);
  }

  protected load(page: number): void {
    this.failed.set(false);
    this.api
      .kardex(this.projectId, this.productId, page, this.warehouseId())
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (kardex) => this.kardex.set(kardex),
        error: () => this.failed.set(true),
      });
  }

  /** Receipts and transfers in add, the rest take away: shown with an explicit sign. */
  protected signed(quantity: string): string {
    return Number(quantity) > 0 ? `+${quantity}` : quantity;
  }
}
