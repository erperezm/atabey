import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { PasswordReset } from '../../core/auth/password-reset';
import { Notifier } from '../../core/notifications/notifier';
import { MIN_PASSWORD_LENGTH } from '../profile/password-form';

/**
 * "Choose a new password" (ATB-1.4): where the link of the email lands. The token and email come
 * from the address; after a successful reset the person goes to sign in with the new password.
 */
@Component({
  selector: 'app-reset-password-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './reset-password-page.html',
  styleUrl: './login-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ResetPasswordPage {
  private readonly passwordReset = inject(PasswordReset);
  private readonly notifier = inject(Notifier);
  private readonly transloco = inject(TranslocoService);
  private readonly router = inject(Router);
  private readonly query = inject(ActivatedRoute).snapshot.queryParamMap;

  private readonly token = this.query.get('token') ?? '';
  private readonly email = this.query.get('email') ?? '';

  /** A link without its token or email cannot work: say so instead of showing a useless form. */
  protected readonly linkIsBroken = !this.token || !this.email;
  protected readonly minLength = MIN_PASSWORD_LENGTH;
  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    password: ['', [Validators.required, Validators.minLength(MIN_PASSWORD_LENGTH)]],
    confirmation: ['', Validators.required],
  });

  protected submit(): void {
    if (this.busy()) {
      return;
    }
    this.error.set(null);
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const { password, confirmation } = this.form.getRawValue();
    if (password !== confirmation) {
      this.error.set(this.transloco.translate('password.mismatch'));
      return;
    }

    this.busy.set(true);
    this.passwordReset
      .reset({ token: this.token, email: this.email, password, passwordConfirmation: confirmation })
      .subscribe({
        next: () => {
          this.notifier.success(this.transloco.translate('reset.done'));
          void this.router.navigateByUrl('/login');
        },
        error: (err: HttpErrorResponse) => {
          this.busy.set(false);
          this.error.set(this.messageFor(err));
        },
      });
  }

  private messageFor(err: HttpErrorResponse): string {
    const errors = (err.error as { errors?: Record<string, string[]> } | null)?.errors;
    const first = err.status === 422 ? Object.values(errors ?? {})[0]?.[0] : undefined;
    return first ?? this.transloco.translate('reset.error');
  }
}
