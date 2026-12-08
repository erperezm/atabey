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
import { ActivatedRoute, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { Observable } from 'rxjs';

import { CanDirective } from '../../core/projects/can.directive';
import { Location, LocationInput, LocationsApi } from './locations-api';
import { Warehouse, WarehousesApi } from './warehouses-api';

/**
 * The locations of the warehouses (ATB-7.1): everyone reads the list; the project admin adds,
 * renames, switches off and deletes. The general location is always there and cannot be removed.
 */
@Component({
  selector: 'app-locations-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
  ],
  templateUrl: './locations-page.html',
  styleUrl: './locations-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class LocationsPage implements OnInit {
  private readonly api = inject(LocationsApi);
  private readonly warehousesApi = inject(WarehousesApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly locations = signal<Location[] | null>(null);
  protected readonly warehouses = signal<Warehouse[]>([]);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The location being edited, and the one asking to be deleted. */
  protected readonly editing = signal<number | null>(null);
  protected readonly deleting = signal<number | null>(null);
  protected readonly homeLink = ['/projects', this.projectId];

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly addForm = this.fb.group({
    warehouse_id: [0, [Validators.required, Validators.min(1)]],
    name: ['', [Validators.required, Validators.maxLength(80)]],
    description: ['', Validators.maxLength(255)],
  });
  protected readonly editForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
    description: ['', Validators.maxLength(255)],
    active: [true],
  });

  ngOnInit(): void {
    this.warehousesApi
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe((warehouses) => {
        this.warehouses.set(warehouses);
        // A new location goes, unless chosen otherwise, to the warehouse the member works in.
        if (this.addForm.controls.warehouse_id.value === 0) {
          const mine = warehouses.find((w) => w.is_mine) ?? warehouses[0];
          this.addForm.controls.warehouse_id.setValue(mine?.id ?? 0);
        }
      });
    this.reload();
  }

  protected add(): void {
    if (this.addForm.invalid || this.busy()) {
      this.addForm.markAllAsTouched();
      return;
    }
    const { warehouse_id, ...rest } = this.addForm.getRawValue();
    this.run(this.api.create(this.projectId, { ...this.input(rest), warehouse_id }), () =>
      this.addForm.patchValue({ name: '', description: '' }),
    );
  }

  protected startEdit(location: Location): void {
    this.deleting.set(null);
    this.error.set(null);
    this.editForm.setValue({
      name: location.name,
      description: location.description ?? '',
      active: location.active,
    });
    this.editing.set(location.id);
  }

  protected save(location: Location): void {
    if (this.editForm.invalid || this.busy()) {
      this.editForm.markAllAsTouched();
      return;
    }
    const value = this.editForm.getRawValue();
    this.run(
      this.api.update(this.projectId, location.id, { ...this.input(value), active: value.active }),
      () => this.editing.set(null),
    );
  }

  protected remove(location: Location): void {
    this.run(this.api.remove(this.projectId, location.id), () => this.deleting.set(null));
  }

  private input(value: { name: string; description: string }): LocationInput {
    return { name: value.name.trim(), description: value.description.trim() || null };
  }

  /** Runs a change, then shows the fresh list; shows the server's reason when it refuses. */
  private run(request: Observable<unknown>, done: () => void): void {
    this.busy.set(true);
    this.error.set(null);
    request.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.busy.set(false);
        done();
        this.reload();
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
        // A refused change (422) names the field; a conflict (409) says why in one sentence.
        const reason =
          err.status === 422
            ? Object.values(body?.errors ?? {})[0]?.[0]
            : err.status === 409
              ? body?.message
              : undefined;
        this.error.set(reason ?? this.transloco.translate('locations.error'));
      },
    });
  }

  /** The name of a location's warehouse, for the list. */
  protected warehouseName(id: number): string {
    return this.warehouses().find((w) => w.id === id)?.name ?? '';
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (locations) => this.locations.set(locations),
        error: () => this.failed.set(true),
      });
  }
}
