import { HttpContextToken, HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { TranslocoService } from '@jsverse/transloco';
import { catchError, switchMap, throwError } from 'rxjs';

import { Notifier } from '../notifications/notifier';
import { Csrf } from './csrf';
import { SessionEvents } from './session-events';

/** Marks a request that was already replayed once after a 419, so it is never replayed twice. */
const CSRF_RETRIED = new HttpContextToken<boolean>(() => false);

/**
 * Set on a request whose screen shows the API error itself (for example the installer), so the
 * generic 403 toast is not shown on top of it.
 */
export const HANDLES_OWN_ERRORS = new HttpContextToken<boolean>(() => false);

/**
 * Central reaction to API failures:
 *
 * - 401: the session expired; announce it through {@link SessionEvents}.
 * - 403: the user lacks permission; show a message.
 * - 419: the CSRF token expired; fetch a fresh cookie and replay the request once.
 *
 * The original error is always re-thrown so callers can still handle it (for example
 * validation errors on a form).
 */
export const apiErrorInterceptor: HttpInterceptorFn = (req, next) => {
  const csrf = inject(Csrf);
  const sessionEvents = inject(SessionEvents);
  const notifier = inject(Notifier);
  const transloco = inject(TranslocoService);

  return next(req).pipe(
    catchError((error: unknown) => {
      if (!(error instanceof HttpErrorResponse)) {
        return throwError(() => error);
      }

      switch (error.status) {
        case 419:
          if (!req.context.get(CSRF_RETRIED)) {
            const replay = req.clone({ context: req.context.set(CSRF_RETRIED, true) });
            return csrf.refresh().pipe(switchMap(() => next(replay)));
          }
          break;
        case 401:
          sessionEvents.notifyExpired();
          break;
        case 403:
          if (!req.context.get(HANDLES_OWN_ERRORS)) {
            notifier.error(transloco.translate('errors.forbidden'));
          }
          break;
      }
      return throwError(() => error);
    }),
  );
};
