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

import { ClosedMonth, PeriodsApi } from './periods-api';

/**
 * Closing months of the books (ATB-16.6): once the admin closes a month, nothing can be posted or
 * undone with a date inside it until it is reopened. The server enforces it for every document.
 */
@Component({
  selector: 'app-periods-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './periods-page.html',
  styleUrl: './periods-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PeriodsPage implements OnInit {
  private readonly api = inject(PeriodsApi);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly months = signal<ClosedMonth[] | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly homeLink = ['/projects', this.projectId];
  protected readonly form = inject(FormBuilder).nonNullable.group({
    month: ['', [Validators.required, Validators.pattern(/^\d{4}-(0[1-9]|1[0-2])$/)]],
  });

  ngOnInit(): void {
    this.reload();
  }

  protected close(): void {
    if (this.form.invalid) {
      return;
    }
    this.run(this.api.close(this.projectId, this.form.getRawValue().month), () =>
      this.form.reset({ month: '' }),
    );
  }

  protected reopen(month: ClosedMonth): void {
    this.run(this.api.reopen(this.projectId, month.month));
  }

  private run(call: Observable<unknown>, done?: () => void): void {
    this.busy.set(true);
    this.error.set(null);
    call.pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
      next: () => {
        this.busy.set(false);
        done?.();
        this.reload();
      },
      error: (e: HttpErrorResponse) => {
        this.busy.set(false);
        const errors = (e.error as { errors?: Record<string, string[]> } | null)?.errors;
        this.error.set(
          (errors ? Object.values(errors)[0]?.[0] : undefined) ??
            this.transloco.translate('periods.error'),
        );
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({ next: (r) => this.months.set(r.data), error: () => this.failed.set(true) });
  }
}
