import { Injectable, inject } from '@angular/core';
import { Observable, switchMap } from 'rxjs';

import { ApiClient } from '../http/api-client';
import { Csrf } from '../http/csrf';

/** What the "choose a new password" link carries, plus the new password typed twice. */
export interface PasswordResetData {
  token: string;
  email: string;
  password: string;
  passwordConfirmation: string;
}

/**
 * "I forgot my password" by email (ATB-1.4). Both calls are made by someone who is not signed
 * in, so the CSRF cookie is requested first, as for signing in.
 */
@Injectable({ providedIn: 'root' })
export class PasswordReset {
  private readonly api = inject(ApiClient);
  private readonly csrf = inject(Csrf);

  /** Asks for the email with the link. The answer is the same whether or not the email exists. */
  requestLink(email: string): Observable<void> {
    return this.csrf
      .refresh()
      .pipe(switchMap(() => this.api.post<void>('forgot-password', { email })));
  }

  /** Sets the new password with the token from the email. */
  reset(data: PasswordResetData): Observable<void> {
    return this.csrf.refresh().pipe(
      switchMap(() =>
        this.api.post<void>('reset-password', {
          token: data.token,
          email: data.email,
          password: data.password,
          password_confirmation: data.passwordConfirmation,
        }),
      ),
    );
  }
}
