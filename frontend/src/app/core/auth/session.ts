import { DestroyRef, Injectable, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Router } from '@angular/router';
import { Observable, catchError, finalize, firstValueFrom, map, of, switchMap, tap } from 'rxjs';

import { ApiClient } from '../http/api-client';
import { Csrf } from '../http/csrf';
import { SessionEvents } from '../http/session-events';
import { Lang } from '../i18n/i18n.config';

/** A project the signed-in user belongs to, with their role in it. */
export interface UserProject {
  id: number;
  name: string;
  role: 'viewer' | 'operator' | 'admin';
}

/** The signed-in user, as `GET /api/user` and `POST /api/login` answer (`UserResource`). */
export interface CurrentUser {
  id: number;
  name: string;
  email: string;
  /** Chosen interface language, saved in the profile; null until the user picks one. */
  language: Lang | null;
  is_platform_admin: boolean;
  /** The project worked in last: it opens after signing in (used once projects have screens). */
  last_project_id: number | null;
  projects: UserProject[];
}

/**
 * Who is signed in (ATB-1.1).
 *
 * The session lives in a cookie that the browser sends by itself; this service only mirrors
 * who it belongs to, so screens and guards can ask. It never stores a token or password.
 */
@Injectable({ providedIn: 'root' })
export class Session {
  private readonly api = inject(ApiClient);
  private readonly csrf = inject(Csrf);
  private readonly router = inject(Router);

  private readonly currentUser = signal<CurrentUser | null>(null);
  private restored: Promise<CurrentUser | null> | null = null;

  /** The signed-in user, or null. */
  readonly user = this.currentUser.asReadonly();

  constructor() {
    // The API answered 401 on a request made while signed in: the session ended elsewhere.
    inject(SessionEvents)
      .expired$.pipe(takeUntilDestroyed(inject(DestroyRef)))
      .subscribe(() => this.expire());
  }

  /**
   * Finds out, once per page load, whether the cookie belongs to a signed-in user.
   * Guards wait for it before deciding where to send the person.
   */
  restore(): Promise<CurrentUser | null> {
    this.restored ??= firstValueFrom(
      this.api.get<CurrentUser>('user').pipe(
        tap((user) => this.currentUser.set(user)),
        catchError(() => of(null)),
      ),
    );
    return this.restored;
  }

  /** Signs in. The CSRF cookie is requested first, as Sanctum's SPA mode requires. */
  login(email: string, password: string): Observable<CurrentUser> {
    return this.csrf.refresh().pipe(
      switchMap(() => this.api.post<CurrentUser>('login', { email, password })),
      tap((user) => {
        this.restored = Promise.resolve(user);
        this.currentUser.set(user);
      }),
    );
  }

  /** What a user may change about themselves (ATB-1.2). Only the fields given are sent. */
  updateProfile(changes: { name?: string; language?: Lang }): Observable<CurrentUser> {
    return this.api
      .patch<CurrentUser>('profile', changes)
      .pipe(tap((user) => this.currentUser.set(user)));
  }

  /** Changes the password (ATB-1.3). The server ends every other session; this one stays. */
  changePassword(
    currentPassword: string,
    password: string,
    passwordConfirmation: string,
  ): Observable<void> {
    return this.api.put<void>('profile/password', {
      current_password: currentPassword,
      password,
      password_confirmation: passwordConfirmation,
    });
  }

  /** Ends the session on the server, forgets the user and goes to the sign-in screen. */
  logout(): Observable<void> {
    return this.api.post<void>('logout').pipe(
      map(() => undefined),
      // Whatever the server said, this browser no longer treats the person as signed in.
      finalize(() => {
        this.forget();
        void this.router.navigate(['/login']);
      }),
    );
  }

  /** Drops the user and the cached answer, so guards ask the API again instead of trusting it. */
  private forget(): void {
    this.currentUser.set(null);
    this.restored = Promise.resolve(null);
  }

  private expire(): void {
    if (this.currentUser() === null) {
      return; // nobody was signed in: a 401 is the normal answer, not an expiry
    }
    this.forget();
    void this.router.navigate(['/login'], { queryParams: { returnUrl: this.router.url } });
  }
}
