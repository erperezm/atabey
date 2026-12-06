import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { environment } from '../../../environments/environment';

/**
 * Requests the XSRF-TOKEN cookie from Laravel Sanctum.
 *
 * Angular's `HttpClient` then copies that cookie into the `X-XSRF-TOKEN` header of every
 * mutating same-origin request, which is what Sanctum's SPA mode expects.
 */
@Injectable({ providedIn: 'root' })
export class Csrf {
  private readonly http = inject(HttpClient);

  refresh(): Observable<unknown> {
    return this.http.get(environment.csrfCookieUrl);
  }
}
