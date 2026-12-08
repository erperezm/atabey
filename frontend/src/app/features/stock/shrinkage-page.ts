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
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { Notifier } from '../../core/notifications/notifier';
import { CanDirective } from '../../core/projects/can.directive';
import { VoidPanel } from '../../core/ui/void-panel';
import { StockApi, StockBatch, StockDetail, StockSummary } from './stock-api';
import { Shrinkage, ShrinkageApi, ShrinkageList } from './shrinkage-api';
import { ShrinkageReason, ShrinkageReasonsApi } from './shrinkage-reasons-api';

/**
 * Writes goods off as shrinkage (ATB-7.4): which batch, in which location, how much and why. The
 * reason is picked from the project's own list. The cost of what was lost is fixed by the server
 * and shown only to those who may see costs. Only people who may write off see the form.
 */
@Component({
  selector: 'app-shrinkage-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
    VoidPanel,
  ],
  templateUrl: './shrinkage-page.html',
  styleUrl: './shrinkage-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ShrinkagePage implements OnInit {
  private readonly api = inject(ShrinkageApi);
  private readonly stockApi = inject(StockApi);
  private readonly reasonsApi = inject(ShrinkageReasonsApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly products = signal<StockSummary[]>([]);
  protected readonly detail = signal<StockDetail | null>(null);
  protected readonly reasons = signal<ShrinkageReason[]>([]);
  protected readonly history = signal<ShrinkageList | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** Messages of the server by field, plus `_` for a failure without one. */
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly voidError = signal<string | null>(null);
  /** The voided write-off asking to be deleted. */
  protected readonly deleting = signal<number | null>(null);
  protected readonly stockLink = ['/projects', this.projectId, 'stock'];
  protected readonly reasonsLink = ['/projects', this.projectId, 'shrinkage-reasons'];

  protected readonly form = this.fb.group({
    product_id: [null as number | null, Validators.required],
    batch_id: [null as number | null, Validators.required],
    location_id: [null as number | null, Validators.required],
    shrinkage_reason_id: [null as number | null, Validators.required],
    quantity: [null as number | null, [Validators.required, Validators.min(0.001)]],
    note: ['', Validators.maxLength(255)],
  });

  /** The batch picked, with where it is. */
  protected readonly batch = signal<StockBatch | null>(null);
  private readonly placeId = signal<number | null>(null);

  /** How much the place holds, which is the most that can be written off. */
  protected readonly available = computed(() => {
    const place = this.batch()?.locations.find((l) => l.location_id === this.placeId());
    return place ? Number(place.quantity) : null;
  });

  ngOnInit(): void {
    this.stockApi
      .list(this.projectId, {})
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.products.set(page.data),
        error: () => this.failed.set(true),
      });
    this.reasonsApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((reasons) => this.reasons.set(reasons));
    this.loadHistory(1);
  }

  protected loadHistory(page: number): void {
    this.api
      .list(this.projectId, page)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (answer) => this.history.set(answer),
        error: () => this.failed.set(true),
      });
  }

  /** Picking a product loads its batches that still have stock. */
  protected productPicked(): void {
    this.detail.set(null);
    this.batch.set(null);
    this.placeId.set(null);
    this.form.patchValue({ batch_id: null, location_id: null });
    const id = this.form.controls.product_id.value;
    if (id === null) return;
    this.loadDetail(id);
  }

  protected batchPicked(): void {
    const id = this.form.controls.batch_id.value;
    const batch = this.detail()?.batches.find((b) => b.id === id) ?? null;
    this.batch.set(batch);
    // A batch held in one place has only one possible origin.
    const only = batch?.locations.length === 1 ? batch.locations[0].location_id : null;
    this.form.patchValue({ location_id: only });
    this.placeId.set(only);
  }

  protected placePicked(): void {
    this.placeId.set(this.form.controls.location_id.value);
  }

  /** `Warehouse / Location`, so the same name in two warehouses can be told apart. */
  protected label(warehouse: string, location: string): string {
    return `${warehouse} / ${location}`;
  }

  protected save(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.errors.set({});
    const value = this.form.getRawValue();

    this.api
      .create(this.projectId, {
        batch_id: value.batch_id as number,
        location_id: value.location_id as number,
        shrinkage_reason_id: value.shrinkage_reason_id as number,
        quantity: value.quantity as number,
        note: value.note.trim() || null,
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.busy.set(false);
          this.notifier.success(this.transloco.translate('shrinkage.saved'));
          this.form.patchValue({ quantity: null, note: '' });
          this.reloadBatches();
          this.loadHistory(1);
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
              : { _: body?.message ?? this.transloco.translate('shrinkage.error') },
          );
        },
      });
  }

  /** Voids the write-off with the reason typed; the goods return to the stock. */
  protected voidRow(row: Shrinkage, reason: string, page: number): void {
    if (this.busy()) return;
    this.voidError.set(null);
    this.busy.set(true);
    this.api
      .void(this.projectId, row.id, reason)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.busy.set(false);
          this.notifier.success(this.transloco.translate('shrinkage.voided'));
          this.reloadBatches();
          this.loadHistory(page);
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string } | null;
          this.voidError.set(body?.message ?? this.transloco.translate('shrinkage.error'));
        },
      });
  }

  /** Deletes a voided write-off after review; its stock movements stay as history. */
  protected remove(row: Shrinkage, page: number): void {
    if (this.busy()) return;
    this.busy.set(true);
    this.voidError.set(null);
    this.api
      .remove(this.projectId, row.id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: () => {
          this.busy.set(false);
          this.deleting.set(null);
          this.loadHistory(page);
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          const body = err.error as { message?: string } | null;
          this.voidError.set(body?.message ?? this.transloco.translate('shrinkage.error'));
        },
      });
  }

  /** Reads the batches again after a write-off, keeping the product and batch picked. */
  private reloadBatches(): void {
    const id = this.form.controls.product_id.value;
    if (id !== null) this.loadDetail(id);
  }

  private loadDetail(productId: number): void {
    this.stockApi
      .detail(this.projectId, productId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((detail) => {
        this.detail.set(detail);
        const batch =
          detail.batches.find((b) => b.id === this.form.controls.batch_id.value) ?? null;
        this.batch.set(batch);
        if (batch === null) {
          this.form.patchValue({ batch_id: null, location_id: null });
          this.placeId.set(null);
        }
      });
  }
}
