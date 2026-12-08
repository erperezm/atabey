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
import { Observable } from 'rxjs';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { CanDirective } from '../../core/projects/can.directive';
import { Unit, UnitInput, UnitsApi } from './units-api';

/**
 * Units of measure (ATB-3.2): everyone reads the list; the buttons to add, rename and delete
 * show only to those whose role allows it. The API enforces the same rules.
 */
@Component({
  selector: 'app-units-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
  ],
  templateUrl: './units-page.html',
  styleUrl: './units-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class UnitsPage implements OnInit {
  private readonly api = inject(UnitsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly units = signal<Unit[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The unit being renamed, and the one asking to be deleted. */
  protected readonly editing = signal<number | null>(null);
  protected readonly deleting = signal<number | null>(null);
  protected readonly homeLink = ['/projects', this.projectId];

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly addForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(60)]],
    symbol: ['', [Validators.required, Validators.maxLength(12)]],
  });
  protected readonly renameForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(60)]],
    symbol: ['', [Validators.required, Validators.maxLength(12)]],
  });

  ngOnInit(): void {
    this.reload();
  }

  protected add(): void {
    if (this.addForm.invalid || this.busy()) {
      this.addForm.markAllAsTouched();
      return;
    }
    this.run(this.api.create(this.projectId, this.trimmed(this.addForm.getRawValue())), () =>
      this.addForm.reset(),
    );
  }

  protected startEdit(unit: Unit): void {
    this.deleting.set(null);
    this.error.set(null);
    this.renameForm.setValue({ name: unit.name, symbol: unit.symbol });
    this.editing.set(unit.id);
  }

  protected save(unit: Unit): void {
    if (this.renameForm.invalid || this.busy()) {
      this.renameForm.markAllAsTouched();
      return;
    }
    this.run(
      this.api.update(this.projectId, unit.id, this.trimmed(this.renameForm.getRawValue())),
      () => this.editing.set(null),
    );
  }

  protected remove(unit: Unit): void {
    this.run(this.api.remove(this.projectId, unit.id), () => this.deleting.set(null));
  }

  private trimmed(value: UnitInput): UnitInput {
    return { name: value.name.trim(), symbol: value.symbol.trim() };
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
        this.error.set(reason ?? this.transloco.translate('units.error'));
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (units) => this.units.set(units),
        error: () => this.failed.set(true),
      });
  }
}
