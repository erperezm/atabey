import { Injectable } from '@angular/core';
import { Observable, Subject } from 'rxjs';

/**
 * Broadcasts session-level events raised by the HTTP layer.
 *
 * The authentication feature (ATB-1.1) subscribes to {@link SessionEvents.expired$} to send the
 * user to the login screen; the HTTP layer itself stays unaware of routing.
 */
@Injectable({ providedIn: 'root' })
export class SessionEvents {
  private readonly expiredSubject = new Subject<void>();

  /** Emits whenever the API answers 401: the cookie session is missing or expired. */
  readonly expired$: Observable<void> = this.expiredSubject.asObservable();

  notifyExpired(): void {
    this.expiredSubject.next();
  }
}
