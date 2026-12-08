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
import { Observable } from 'rxjs';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { CanDirective } from '../../core/projects/can.directive';
import { Notifier } from '../../core/notifications/notifier';
import { VoidPanel } from '../../core/ui/void-panel';
import { Location, LocationsApi } from '../warehouse/locations-api';
import { Warehouse, WarehousesApi } from '../warehouse/warehouses-api';
import {
  StockApi,
  StockBatch,
  StockDetail,
  StockSummary,
  StockTransfer,
  StockTransferPage,
} from './stock-api';

/**
 * Moves a batch from one location to another inside a warehouse (ATB-7.3), or sends it to another
 * warehouse where it waits in transit until it is received or called back (ATB-7.8), and lists the moves
 * made. The total stock and the cost of the batch do not change; who moved it, when and why stay
 * on the record. Only people who may move stock see the form; everyone in the project reads the list.
 */
@Component({
  selector: 'app-stock-transfers-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
    VoidPanel,
  ],
  templateUrl: './stock-transfers-page.html',
  styleUrl: './stock-transfers-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class StockTransfersPage implements OnInit {
  private readonly api = inject(StockApi);
  private readonly locationsApi = inject(LocationsApi);
  private readonly warehousesApi = inject(WarehousesApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly products = signal<StockSummary[]>([]);
  protected readonly detail = signal<StockDetail | null>(null);
  protected readonly locations = signal<Location[]>([]);
  protected readonly warehouses = signal<Warehouse[]>([]);
  /** What is on its way between warehouses, waiting to be received. */
  protected readonly transit = signal<StockTransfer[]>([]);
  /** The place chosen for each transfer in transit, by id; empty means the general one. */
  protected readonly landAt = signal<Record<number, number | null>>({});
  protected readonly history = signal<StockTransferPage | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  /** Messages of the server by field, plus `_` for a failure without one. */
  protected readonly errors = signal<Record<string, string>>({});
  /** The voided transfer asking to be deleted. */
  protected readonly deleting = signal<number | null>(null);
  /** What went wrong with a void, shown next to its reason. */
  protected readonly voidError = computed(() => this.errors()['_'] ?? null);
  protected readonly stockLink = ['/projects', this.projectId, 'stock'];

  protected readonly form = this.fb.group({
    product_id: [null as number | null, Validators.required],
    batch_id: [null as number | null, Validators.required],
    from_location_id: [null as number | null, Validators.required],
    /** Inside this warehouse, or to another one with a stop in transit. */
    destination: ['location' as 'location' | 'warehouse'],
    to_location_id: [null as number | null, Validators.required],
    to_warehouse_id: [null as number | null],
    quantity: [null as number | null, [Validators.required, Validators.min(0.001)]],
    note: ['', Validators.maxLength(255)],
  });

  /** The batch picked, with where it is. */
  protected readonly batch = signal<StockBatch | null>(null);
  /** The origin picked among the places that hold the batch. */
  private readonly fromId = signal<number | null>(null);

  /** How much the origin holds, which is the most that can be moved. */
  protected readonly available = computed(() => {
    const from = this.batch()?.locations.find((l) => l.location_id === this.fromId());
    return from ? Number(from.quantity) : null;
  });

  /** Places the goods can go: active ones of the same warehouse as the origin, other than it. */
  protected readonly destinations = computed(() => {
    const from = this.batch()?.locations.find((l) => l.location_id === this.fromId());
    if (!from) return [];
    return this.locations().filter(
      (l) => l.active && l.warehouse_id === from.warehouse_id && l.id !== from.location_id,
    );
  });

  /** Warehouses the goods could be sent to: the active ones other than the origin's. */
  protected readonly otherWarehouses = computed(() => {
    const from = this.batch()?.locations.find((l) => l.location_id === this.fromId());
    return this.warehouses().filter((w) => w.active && w.id !== from?.warehouse_id);
  });

  ngOnInit(): void {
    this.warehousesApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((warehouses) => this.warehouses.set(warehouses));
    this.loadTransit();
    this.api
      .list(this.projectId, {})
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (page) => this.products.set(page.data),
        error: () => this.failed.set(true),
      });
    this.locationsApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((locations) => this.locations.set(locations));
    this.loadHistory(1);
  }

  protected loadTransit(): void {
    this.api
      .transfers(this.projectId, 1, 'in_transit')
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((page) => this.transit.set(page.data));
  }

  /** Switching between "inside this warehouse" and "to another warehouse" changes what is asked. */
  protected destinationChanged(): void {
    const warehouse = this.form.controls.destination.value === 'warehouse';
    const { to_location_id, to_warehouse_id } = this.form.controls;
    to_location_id.setValidators(warehouse ? [] : [Validators.required]);
    to_warehouse_id.setValidators(warehouse ? [Validators.required] : []);
    to_location_id.setValue(null);
    to_warehouse_id.setValue(null);
    to_location_id.updateValueAndValidity();
    to_warehouse_id.updateValueAndValidity();
  }

  protected loadHistory(page: number): void {
    this.api
      .transfers(this.projectId, page)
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
    this.fromId.set(null);
    this.form.patchValue({ batch_id: null, from_location_id: null, to_location_id: null });
    const id = this.form.controls.product_id.value;
    if (id === null) return;
    this.api
      .detail(this.projectId, id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((detail) => this.detail.set(detail));
  }

  protected batchPicked(): void {
    const id = this.form.controls.batch_id.value;
    const batch = this.detail()?.batches.find((b) => b.id === id) ?? null;
    this.batch.set(batch);
    // A batch held in one place has only one possible origin.
    const only = batch?.locations.length === 1 ? batch.locations[0].location_id : null;
    this.form.patchValue({ from_location_id: only, to_location_id: null });
    this.fromId.set(only);
  }

  protected fromPicked(): void {
    this.fromId.set(this.form.controls.from_location_id.value);
    this.form.patchValue({ to_location_id: null });
  }

  /** `Warehouse / Location`, so the same name in two warehouses can be told apart. */
  protected label(warehouse: string, location: string): string {
    return `${warehouse} / ${location}`;
  }

  protected warehouseOf(location: Location): string {
    return (
      this.batch()?.locations.find((l) => l.warehouse_id === location.warehouse_id)?.warehouse ?? ''
    );
  }

  protected save(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.errors.set({});
    const value = this.form.getRawValue();

    const common = {
      batch_id: value.batch_id as number,
      from_location_id: value.from_location_id as number,
      quantity: value.quantity as number,
      note: value.note.trim() || null,
    };
    const request =
      value.destination === 'warehouse'
        ? this.api.ship(this.projectId, {
            ...common,
            to_warehouse_id: value.to_warehouse_id as number,
          })
        : this.api.transfer(this.projectId, {
            ...common,
            to_location_id: value.to_location_id as number,
          });

    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.busy.set(false);
        this.notifier.success(this.transloco.translate('stock.transfers.saved'));
        // The same product stays picked: moving a few batches in a row is the usual job.
        this.form.patchValue({ quantity: null, note: '' });
        this.productPickedKeep();
        this.loadHistory(1);
        this.loadTransit();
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
            : { _: body?.message ?? this.transloco.translate('stock.transfers.error') },
        );
      },
    });
  }

  /** The places of the destination warehouse where goods in transit can be put. */
  protected placesFor(move: StockTransfer): Location[] {
    return this.locations().filter((l) => l.active && l.warehouse_id === move.to_warehouse?.id);
  }

  protected chooseLanding(id: number, locationId: number | null): void {
    this.landAt.update((all) => ({ ...all, [id]: locationId }));
  }

  /** Receives goods in transit at the destination; without a choice they go to its general location. */
  protected receive(move: StockTransfer): void {
    this.land(
      move,
      this.api.receive(this.projectId, move.id, this.landAt()[move.id] ?? null),
      'received',
    );
  }

  /** Voids a transfer that was made or received: the goods return to where they left. */
  protected voidMove(move: StockTransfer, reason: string): void {
    if (this.busy()) return;
    this.land(move, this.api.voidTransfer(this.projectId, move.id, reason), 'voided');
  }

  /** Deletes a voided transfer after review; its stock movements stay as history. */
  protected remove(move: StockTransfer): void {
    this.deleting.set(null);
    this.land(move, this.api.removeTransfer(this.projectId, move.id), 'deleted');
  }

  /** Calls goods in transit back to their origin warehouse. */
  protected callBack(move: StockTransfer): void {
    this.land(move, this.api.cancel(this.projectId, move.id, null), 'cancelled');
  }

  private land(move: StockTransfer, request: Observable<unknown>, done: string): void {
    if (this.busy()) return;
    this.busy.set(true);
    this.errors.set({});
    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.busy.set(false);
        this.notifier.success(this.transloco.translate(`stock.transfers.${done}`));
        this.loadTransit();
        this.loadHistory(1);
        this.productPickedKeep();
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
        this.errors.set({
          _:
            Object.values(body?.errors ?? {})[0]?.[0] ??
            body?.message ??
            this.transloco.translate('stock.transfers.error'),
        });
      },
    });
  }

  /** Reads the batches again after a move, keeping the product and batch picked. */
  private productPickedKeep(): void {
    const id = this.form.controls.product_id.value;
    if (id === null) return;
    this.api
      .detail(this.projectId, id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((detail) => {
        this.detail.set(detail);
        const batch =
          detail.batches.find((b) => b.id === this.form.controls.batch_id.value) ?? null;
        this.batch.set(batch);
        if (batch === null) {
          this.form.patchValue({ batch_id: null, from_location_id: null, to_location_id: null });
          this.fromId.set(null);
        }
      });
  }
}
