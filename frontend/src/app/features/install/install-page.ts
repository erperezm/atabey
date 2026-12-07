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
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';
import { Observable } from 'rxjs';

import { InstallApi, InstallStatus, Requirements, SchedulerStatus } from './install-api';

/** Screens of the wizard, in order. */
type Step = 'token' | 'requirements' | 'database' | 'admin' | 'done';

/**
 * Web installer and updater (ATB-0.8).
 *
 * It asks the backend where the installer stands and shows the matching screen: a hint when
 * the token file is missing, the wizard for a first installation, the updater when the token
 * was changed after an installation, and a closed notice otherwise. The backend does every
 * check; this screen only guides the person and shows the answers.
 */
@Component({
  selector: 'app-install-page',
  imports: [ReactiveFormsModule, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './install-page.html',
  styleUrl: './install-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class InstallPage implements OnInit {
  private readonly api = inject(InstallApi);
  private readonly destroyRef = inject(DestroyRef);
  private readonly transloco = inject(TranslocoService);
  private readonly fb = inject(FormBuilder).nonNullable;

  protected readonly status = signal<InstallStatus | null>(null);
  protected readonly step = signal<Step>('token');
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly requirements = signal<Requirements | null>(null);
  protected readonly databaseOk = signal(false);
  protected readonly scheduler = signal<SchedulerStatus | null>(null);
  protected readonly updated = signal<{ from: string | null; to: string } | null>(null);
  protected readonly stepOrder: readonly Step[] = ['token', 'requirements', 'database', 'admin'];

  protected readonly tokenForm = this.fb.group({ token: ['', Validators.required] });

  protected readonly databaseForm = this.fb.group({
    host: ['127.0.0.1', Validators.required],
    port: [3306, [Validators.required, Validators.min(1), Validators.max(65535)]],
    database: ['', Validators.required],
    username: ['', Validators.required],
    password: [''],
  });

  protected readonly adminForm = this.fb.group({
    app_url: [this.defaultUrl(), [Validators.required, Validators.pattern(/^https?:\/\/.+/)]],
    locale: this.fb.control<'en' | 'es'>('en'),
    name: ['', Validators.required],
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(10)]],
  });

  ngOnInit(): void {
    // Editing any connection field makes the earlier test result stale.
    this.databaseForm.valueChanges
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe(() => this.databaseOk.set(false));

    this.api.status().subscribe({
      next: (status) => this.status.set(status),
      error: (err: HttpErrorResponse) => this.fail(err),
    });
  }

  /** Step 1: the token is proved by asking for the requirements, which need it. */
  protected checkToken(): void {
    if (this.tokenForm.invalid) {
      return;
    }
    this.run(this.api.requirements(this.tokenForm.controls.token.value), (requirements) => {
      this.requirements.set(requirements);
      this.step.set('requirements');
    });
  }

  protected recheckRequirements(): void {
    this.run(this.api.requirements(this.tokenForm.controls.token.value), (r) =>
      this.requirements.set(r),
    );
  }

  protected goTo(step: Step): void {
    this.error.set(null);
    this.step.set(step);
  }

  protected testDatabase(): void {
    if (this.databaseForm.invalid) {
      this.databaseForm.markAllAsTouched();
      return;
    }
    this.run(
      this.api.testDatabase(this.tokenForm.controls.token.value, this.databaseForm.getRawValue()),
      () => this.databaseOk.set(true),
    );
  }

  protected install(): void {
    if (this.adminForm.invalid) {
      this.adminForm.markAllAsTouched();
      return;
    }
    const { app_url, locale, name, email, password } = this.adminForm.getRawValue();
    this.run(
      this.api.install(this.tokenForm.controls.token.value, {
        database: this.databaseForm.getRawValue(),
        app_url,
        locale,
        admin: { name, email, password },
      }),
      () => {
        this.step.set('done');
        this.checkScheduler();
      },
    );
  }

  /** Asks whether the cron job runs yet; shown on the last screen, and again on demand. */
  protected checkScheduler(): void {
    this.run(this.api.scheduler(this.tokenForm.controls.token.value), (status) =>
      this.scheduler.set(status),
    );
  }

  protected update(): void {
    if (this.tokenForm.invalid) {
      return;
    }
    this.run(this.api.update(this.tokenForm.controls.token.value), (result) =>
      this.updated.set(result),
    );
  }

  /** The app is served from the folder in `<base href>`, so that folder is the proposed APP_URL. */
  private defaultUrl(): string {
    return document.baseURI.replace(/\/+$/, '');
  }

  private run<T>(call: Observable<T>, onSuccess: (value: T) => void): void {
    this.busy.set(true);
    this.error.set(null);
    call.subscribe({
      next: (value) => {
        this.busy.set(false);
        onSuccess(value);
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        this.fail(err);
      },
    });
  }

  /** Shows the message the API sent (already in the user's language) or the first field error. */
  private fail(err: HttpErrorResponse): void {
    const body = err.error as { message?: string } | null;
    this.error.set(body?.message ?? this.transloco.translate('install.errors.generic'));
  }
}
