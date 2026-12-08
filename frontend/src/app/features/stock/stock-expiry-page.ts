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
import { ExpiryList, StockApi } from './stock-api';

/**
 * Batches with stock that are past their expiry date or will be within the project's warning
 * period (ATB-7.5), soonest first, so they are sold or removed in time. Expired batches cannot be
 * sold: they leave as shrinkage. Everyone who can see stock reads it.
 */
@Component({
  selector: 'app-stock-expiry-page',
  imports: [RouterLink, TranslocoPipe],
  templateUrl: './stock-expiry-page.html',
  styleUrl: './stock-expiry-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class StockExpiryPage implements OnInit {
  private readonly api = inject(StockApi);
  private readonly warehousesApi = inject(WarehousesApi);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly list = signal<ExpiryList | null>(null);
  protected readonly warehouses = signal<Warehouse[]>([]);
  protected readonly warehouseId = signal<number | null>(null);
  protected readonly failed = signal(false);
  protected readonly stockLink = ['/projects', this.projectId, 'stock'];
  protected readonly shrinkageLink = ['/projects', this.projectId, 'stock', 'shrinkage'];

  ngOnInit(): void {
    this.warehousesApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((warehouses) => this.warehouses.set(warehouses));
    this.load();
  }

  protected pick(value: string): void {
    this.warehouseId.set(value === '' ? null : Number(value));
    this.load();
  }

  /** `Warehouse / Location (quantity)` for each place that holds the batch. */
  protected places(row: ExpiryList['data'][number]): string {
    return row.locations.map((l) => `${l.warehouse} / ${l.location} (${l.quantity})`).join(', ');
  }

  private load(): void {
    this.failed.set(false);
    this.api
      .expiry(this.projectId, this.warehouseId())
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (list) => this.list.set(list),
        error: () => this.failed.set(true),
      });
  }
}
