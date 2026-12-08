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
import { Warehouse, WarehouseInput, WarehousesApi } from './warehouses-api';

/**
 * The warehouses of the warehouse (ATB-7.1): everyone reads the list; the project admin adds,
 * renames, switches off and deletes. The main warehouse is always there and cannot be removed. Any member picks the one they work in.
 */
@Component({
  selector: 'app-warehouses-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
  ],
  templateUrl: './warehouses-page.html',
  styleUrl: './warehouses-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class WarehousesPage implements OnInit {
  private readonly api = inject(WarehousesApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly warehouses = signal<Warehouse[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The warehouse being edited, and the one asking to be deleted. */
  protected readonly editing = signal<number | null>(null);
  protected readonly deleting = signal<number | null>(null);
  protected readonly homeLink = ['/projects', this.projectId];

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly addForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
    description: ['', Validators.maxLength(255)],
  });
  protected readonly editForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
    description: ['', Validators.maxLength(255)],
    active: [true],
  });

  ngOnInit(): void {
    this.reload();
  }

  protected add(): void {
    if (this.addForm.invalid || this.busy()) {
      this.addForm.markAllAsTouched();
      return;
    }
    this.run(this.api.create(this.projectId, this.input(this.addForm.getRawValue())), () =>
      this.addForm.reset(),
    );
  }

  protected startEdit(warehouse: Warehouse): void {
    this.deleting.set(null);
    this.error.set(null);
    this.editForm.setValue({
      name: warehouse.name,
      description: warehouse.description ?? '',
      active: warehouse.active,
    });
    this.editing.set(warehouse.id);
  }

  protected save(warehouse: Warehouse): void {
    if (this.editForm.invalid || this.busy()) {
      this.editForm.markAllAsTouched();
      return;
    }
    const value = this.editForm.getRawValue();
    this.run(
      this.api.update(this.projectId, warehouse.id, { ...this.input(value), active: value.active }),
      () => this.editing.set(null),
    );
  }

  protected choose(warehouse: Warehouse): void {
    this.run(this.api.choose(this.projectId, warehouse.id), () => undefined);
  }

  protected remove(warehouse: Warehouse): void {
    this.run(this.api.remove(this.projectId, warehouse.id), () => this.deleting.set(null));
  }

  private input(value: { name: string; description: string }): WarehouseInput {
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
        this.error.set(reason ?? this.transloco.translate('warehouses.error'));
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (warehouses) => this.warehouses.set(warehouses),
        error: () => this.failed.set(true),
      });
  }
}
