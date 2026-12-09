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

import { environment } from '../../../environments/environment';
import { RecordHistory } from '../audit/record-history';
import { Notifier } from '../../core/notifications/notifier';
import { PROFIT_METHODS, PRORATION_METHODS, SettingsApi } from './settings-api';

/**
 * Defaults of one project (ATB-2.6): profit method and percentage, ITBIS, proration method and
 * expiry warning days. The API lets in only the project admin and the platform admin; this
 * screen shows what the server answers, including why it refused a value.
 */
@Component({
  selector: 'app-settings-page',
  imports: [
    ReactiveFormsModule,
    RouterLink,
    TranslocoPipe,
    ButtonModule,
    InputTextModule,
    RecordHistory,
  ],
  templateUrl: './settings-page.html',
  styleUrl: './settings-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class SettingsPage implements OnInit {
  private readonly api = inject(SettingsApi);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly destroyRef = inject(DestroyRef);
  protected readonly projectId = Number(inject(ActivatedRoute).snapshot.paramMap.get('id'));

  protected readonly profitMethods = PROFIT_METHODS;
  protected readonly prorationMethods = PRORATION_METHODS;
  protected readonly loaded = signal(false);
  protected readonly failed = signal(false);
  protected readonly busy = signal(false);
  protected readonly errors = signal<Record<string, string>>({});
  protected readonly importLink = ['/projects', this.projectId, 'import'];

  /** Where the project backup is downloaded from. */
  protected readonly backupUrl = `${environment.apiBaseUrl}/projects/${this.projectId}/backup`;
  protected readonly homeLink = ['/projects', this.projectId];

  protected readonly form = inject(FormBuilder).nonNullable.group({
    profit_method: ['margin' as (typeof PROFIT_METHODS)[number]],
    profit_percent: [0, [Validators.required, Validators.min(0)]],
    itbis_rate: [0, [Validators.required, Validators.min(0), Validators.max(100)]],
    prices_include_itbis: [false],
    proration_method: ['quantity' as (typeof PRORATION_METHODS)[number]],
    expiry_warning_days: [0, [Validators.required, Validators.min(0)]],
  });

  ngOnInit(): void {
    this.api
      .get(this.projectId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (settings) => {
          this.form.setValue({
            ...settings,
            profit_percent: Number(settings.profit_percent),
            itbis_rate: Number(settings.itbis_rate),
          });
          this.loaded.set(true);
        },
        error: () => this.failed.set(true),
      });
  }

  protected save(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.errors.set({});

    this.api.update(this.projectId, this.form.getRawValue()).subscribe({
      next: () => {
        this.busy.set(false);
        this.notifier.success(this.transloco.translate('settings.saved'));
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        const fields = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
        if (err.status === 422 && fields) {
          this.errors.set(Object.fromEntries(Object.entries(fields).map(([k, v]) => [k, v[0]])));
        } else {
          this.notifier.error(this.transloco.translate('settings.error'));
        }
      },
    });
  }
}
