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
import { ShrinkageReason, ShrinkageReasonsApi } from './shrinkage-reasons-api';

/**
 * Shrinkage reasons (ATB-7.4): everyone reads the list; the buttons to add, rename and delete
 * show only to those whose role allows it. The API enforces the same rules.
 */
@Component({
  selector: 'app-shrinkage-reasons-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    CanDirective,
  ],
  templateUrl: './shrinkage-reasons-page.html',
  styleUrl: './shrinkage-reasons-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ShrinkageReasonsPage implements OnInit {
  private readonly api = inject(ShrinkageReasonsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly reasons = signal<ShrinkageReason[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  /** The reason being renamed, and the one asking to be deleted. */
  protected readonly editing = signal<number | null>(null);
  protected readonly deleting = signal<number | null>(null);
  protected readonly homeLink = ['/projects', this.projectId];

  private readonly fb = inject(FormBuilder).nonNullable;
  protected readonly addForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
  });
  protected readonly renameForm = this.fb.group({
    name: ['', [Validators.required, Validators.maxLength(80)]],
  });

  ngOnInit(): void {
    this.reload();
  }

  protected add(): void {
    if (this.addForm.invalid || this.busy()) {
      this.addForm.markAllAsTouched();
      return;
    }
    this.run(this.api.create(this.projectId, this.addForm.getRawValue().name.trim()), () =>
      this.addForm.reset(),
    );
  }

  protected startRename(reason: ShrinkageReason): void {
    this.deleting.set(null);
    this.error.set(null);
    this.renameForm.setValue({ name: reason.name });
    this.editing.set(reason.id);
  }

  protected rename(reason: ShrinkageReason): void {
    if (this.renameForm.invalid || this.busy()) {
      this.renameForm.markAllAsTouched();
      return;
    }
    this.run(
      this.api.rename(this.projectId, reason.id, this.renameForm.getRawValue().name.trim()),
      () => this.editing.set(null),
    );
  }

  protected remove(reason: ShrinkageReason): void {
    this.run(this.api.remove(this.projectId, reason.id), () => this.deleting.set(null));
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
        this.error.set(reason ?? this.transloco.translate('shrinkageReasons.error'));
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (reasons) => this.reasons.set(reasons),
        error: () => this.failed.set(true),
      });
  }
}
