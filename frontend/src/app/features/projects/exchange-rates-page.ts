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
import { ExchangeRateStatus } from '../../core/projects/exchange-rate-status';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { ExchangeRates, ExchangeRatesApi } from './exchange-rates-api';

/**
 * The daily USD rate (ATB-2.7): today's rate with its form for whoever may set it, the latest
 * rates, and the history of who changed what. The API decides who may set it; the form is only
 * hidden for everyone else.
 */
@Component({
  selector: 'app-exchange-rates-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './exchange-rates-page.html',
  styleUrl: './exchange-rates-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ExchangeRatesPage implements OnInit {
  private readonly api = inject(ExchangeRatesApi);
  private readonly status = inject(ExchangeRateStatus);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly permissions = inject(ProjectPermissions);
  private readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly data = signal<ExchangeRates | null>(null);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly canSet = computed(() => this.permissions.can('exchange_rate.set'));
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly form = inject(FormBuilder).nonNullable.group({
    rate: [null as number | null, [Validators.required, Validators.min(0.000001)]],
  });

  ngOnInit(): void {
    this.reload();
  }

  protected save(): void {
    const today = this.data()?.today.date;
    if (this.form.invalid || this.busy() || !today) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.error.set(null);

    this.api.set(this.projectId, today, this.form.getRawValue().rate as number).subscribe({
      next: () => {
        this.busy.set(false);
        this.form.reset();
        this.notifier.success(this.transloco.translate('rates.saved'));
        this.status.refresh();
        this.reload();
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const fields = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
        this.error.set(
          (err.status === 422 ? Object.values(fields ?? {})[0]?.[0] : undefined) ??
            this.transloco.translate('rates.error'),
        );
      },
    });
  }

  private reload(): void {
    this.failed.set(false);
    this.api
      .list(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (data) => this.data.set(data),
        error: () => this.failed.set(true),
      });
  }
}
