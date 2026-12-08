import { HttpErrorResponse } from '@angular/common/http';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  computed,
  inject,
  signal,
} from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';

import { Notifier } from '../../core/notifications/notifier';
import { Warehouse, WarehousesApi } from '../warehouse/warehouses-api';
import { CountSheet, CountSheetRow, StockApi, StockCountList } from './stock-api';

/**
 * Physical count of a warehouse (ATB-7.6): the sheet shows what the system holds, the admin types
 * what was found, sees the differences and applies them with a reason. Rows left empty were not
 * counted and stay as they are. The server records who did it and puts it in the audit log.
 */
@Component({
  selector: 'app-stock-count-page',
  imports: [FormsModule, RouterLink, TranslocoPipe],
  templateUrl: './stock-count-page.html',
  styleUrl: './stock-count-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class StockCountPage implements OnInit {
  private readonly api = inject(StockApi);
  private readonly warehousesApi = inject(WarehousesApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly warehouses = signal<Warehouse[]>([]);
  protected readonly sheet = signal<CountSheet | null>(null);
  /** What was typed per row, by `batch:location`; missing or empty means not counted. */
  protected readonly counted = signal<Record<string, string>>({});
  protected readonly reason = signal('');
  protected readonly history = signal<StockCountList | null>(null);
  protected readonly busy = signal(false);
  protected readonly failed = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly stockLink = ['/projects', this.projectId, 'stock'];

  /** Rows with a number typed in, and how far each is from the system. */
  protected readonly entries = computed(() => {
    const typed = this.counted();
    return (this.sheet()?.data ?? [])
      .map((row) => ({ row, value: typed[this.key(row)] }))
      .filter((e) => e.value !== undefined && e.value !== '' && !isNaN(Number(e.value)))
      .map((e) => ({
        ...e,
        counted: Number(e.value),
        difference: Number(e.value) - Number(e.row.system),
      }));
  });

  protected readonly differences = computed(
    () => this.entries().filter((e) => Math.abs(e.difference) > 0.0005).length,
  );

  protected readonly canApply = computed(
    () => this.entries().length > 0 && this.reason().trim() !== '' && !this.busy(),
  );

  ngOnInit(): void {
    this.warehousesApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((warehouses) => this.warehouses.set(warehouses));
    this.loadHistory(1);
  }

  protected key(row: CountSheetRow): string {
    return `${row.batch.id}:${row.location.id}`;
  }

  /** How far the typed number is from the system, signed; empty while nothing is typed. */
  protected differenceOf(row: CountSheetRow): string {
    const entry = this.entries().find((e) => this.key(e.row) === this.key(row));
    if (!entry) return '';
    const d = Math.round(entry.difference * 1000) / 1000;
    return d > 0 ? `+${d}` : String(d);
  }

  protected type(row: CountSheetRow, value: string): void {
    this.counted.update((all) => ({ ...all, [this.key(row)]: value }));
  }

  /** Picking a warehouse loads its sheet and forgets what was typed for another. */
  protected pick(value: string): void {
    this.sheet.set(null);
    this.counted.set({});
    this.error.set(null);
    if (value === '') return;
    this.api
      .countSheet(this.projectId, Number(value))
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (sheet) => this.sheet.set(sheet),
        error: () => this.failed.set(true),
      });
  }

  protected apply(): void {
    const sheet = this.sheet();
    if (!sheet || !this.canApply()) return;
    this.busy.set(true);
    this.error.set(null);
    this.api
      .applyCount(this.projectId, {
        warehouse_id: sheet.warehouse.id,
        reason: this.reason().trim(),
        lines: this.entries().map((e) => ({
          batch_id: e.row.batch.id,
          location_id: e.row.location.id,
          counted: e.counted,
        })),
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.busy.set(false);
          this.notifier.success(this.transloco.translate('stock.count.saved'));
          this.reason.set('');
          this.pick(String(sheet.warehouse.id));
          this.loadHistory(1);
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
          this.error.set(
            Object.values(body?.errors ?? {})[0]?.[0] ??
              body?.message ??
              this.transloco.translate('stock.count.error'),
          );
        },
      });
  }

  protected loadHistory(page: number): void {
    this.api
      .counts(this.projectId, page)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (answer) => this.history.set(answer),
        error: () => this.failed.set(true),
      });
  }
}
