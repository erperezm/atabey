import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { Session } from '../../core/auth/session';
import { Notifier } from '../../core/notifications/notifier';

/** Fewest characters the API accepts for a new password (ATB-1.3). */
export const MIN_PASSWORD_LENGTH = 8;

/**
 * "Change password" (ATB-1.3): the current password plus the new one typed twice. The API
 * checks everything again; here we only spare the person an obvious round trip. Changing it
 * ends the person's other sessions, but not this one.
 */
@Component({
  selector: 'app-password-form',
  imports: [ReactiveFormsModule, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './password-form.html',
  styleUrl: './profile-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class PasswordForm {
  private readonly session = inject(Session);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);

  protected readonly minLength = MIN_PASSWORD_LENGTH;
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    current: ['', Validators.required],
    password: ['', [Validators.required, Validators.minLength(MIN_PASSWORD_LENGTH)]],
    confirmation: ['', Validators.required],
  });

  protected submit(): void {
    if (this.busy()) {
      return;
    }
    const { current, password, confirmation } = this.form.getRawValue();
    this.error.set(null);
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    if (password !== confirmation) {
      this.error.set(this.transloco.translate('password.mismatch'));
      return;
    }

    this.busy.set(true);
    this.session.changePassword(current, password, confirmation).subscribe({
      next: () => {
        this.busy.set(false);
        this.form.reset();
        this.notifier.success(this.transloco.translate('password.changed'));
      },
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        this.error.set(this.messageFor(err));
      },
    });
  }

  /** The first thing the server refused, or a generic message. */
  private messageFor(err: HttpErrorResponse): string {
    const errors = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
    const first = err.status === 422 ? Object.values(errors ?? {})[0]?.[0] : undefined;
    return first ?? this.transloco.translate('password.error');
  }
}
