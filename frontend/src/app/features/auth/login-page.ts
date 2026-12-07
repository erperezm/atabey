import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { TranslocoPipe, TranslocoService } from '@jsverse/transloco';
import { ButtonModule } from 'primeng/button';
import { InputTextModule } from 'primeng/inputtext';

import { Session } from '../../core/auth/session';

/**
 * Sign-in screen (ATB-1.1). The server decides everything: wrong password, unknown email and a
 * deactivated user all get the same message, and five failures in a minute lock the email.
 */
@Component({
  selector: 'app-login-page',
  imports: [ReactiveFormsModule, RouterLink, TranslocoPipe, ButtonModule, InputTextModule],
  templateUrl: './login-page.html',
  styleUrl: './login-page.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class LoginPage {
  private readonly session = inject(Session);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);
  private readonly transloco = inject(TranslocoService);

  protected readonly busy = signal(false);
  protected readonly error = signal<string | null>(null);

  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });

  protected submit(): void {
    if (this.form.invalid || this.busy()) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    const { email, password } = this.form.getRawValue();

    this.session.login(email, password).subscribe({
      next: () => void this.router.navigateByUrl(this.returnUrl()),
      error: (err: HttpErrorResponse) => {
        this.busy.set(false);
        this.form.controls.password.reset('');
        this.error.set(this.messageFor(err));
      },
    });
  }

  /** Where to go after signing in: the page that asked for it, if it is inside the app. */
  private returnUrl(): string {
    const url = this.route.snapshot.queryParamMap.get('returnUrl');
    // Only paths of this app: never an address that sends the person somewhere else.
    return url && url.startsWith('/') && !url.startsWith('//') ? url : '/';
  }

  private messageFor(err: HttpErrorResponse): string {
    const first = (err.error as { errors?: { email?: string[] } } | null)?.errors?.email?.[0];
    return err.status === 422 || err.status === 429
      ? (first ?? this.transloco.translate('login.error'))
      : this.transloco.translate('login.error');
  }
}
