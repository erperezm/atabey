import { HttpClient, HttpContext, HttpHeaders } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { environment } from '../../../environments/environment';
import { HANDLES_OWN_ERRORS } from '../../core/http/api-error-interceptor';

/** Where the installer stands (see `App\Install\InstallState` in the backend). */
export type InstallState = 'token_missing' | 'ready_to_install' | 'locked' | 'ready_to_update';

export interface InstallStatus {
  state: InstallState;
  /** Version of the code that was uploaded. */
  version: string;
  /** Version recorded by the last installation or update, if any. */
  installed_version: string | null;
  token_min_length: number;
}

export interface RequirementCheck {
  key: string;
  label: string;
  ok: boolean;
  detail: string;
}

export interface Requirements {
  passes: boolean;
  checks: RequirementCheck[];
}

export interface DatabaseForm {
  host: string;
  port: number;
  database: string;
  username: string;
  password: string;
}

export interface InstallForm {
  database: DatabaseForm;
  app_url: string;
  locale: 'en' | 'es';
  admin: { name: string; email: string; password: string };
}

/**
 * Calls the installer endpoints. It uses `HttpClient` directly (not `ApiClient`) because these
 * calls run before any session or CSRF cookie exists; the secret goes in `X-Install-Token`.
 */
@Injectable({ providedIn: 'root' })
export class InstallApi {
  private readonly http = inject(HttpClient);

  private readonly base = `${environment.apiBaseUrl}/install`;

  status(): Observable<InstallStatus> {
    return this.http.get<InstallStatus>(`${this.base}/status`);
  }

  requirements(token: string): Observable<Requirements> {
    return this.http.post<Requirements>(`${this.base}/requirements`, {}, this.auth(token));
  }

  testDatabase(token: string, database: DatabaseForm): Observable<{ server_version: string }> {
    return this.http.post<{ server_version: string }>(
      `${this.base}/database`,
      database,
      this.auth(token),
    );
  }

  install(token: string, form: InstallForm): Observable<{ version: string }> {
    return this.http.post<{ version: string }>(this.base, form, this.auth(token));
  }

  update(token: string): Observable<{ from: string | null; to: string }> {
    return this.http.post<{ from: string | null; to: string }>(
      `${this.base}/update`,
      {},
      this.auth(token),
    );
  }

  private auth(token: string): { headers: HttpHeaders; context: HttpContext } {
    return {
      headers: new HttpHeaders({ 'X-Install-Token': token }),
      // The wizard shows the API message itself (wrong token, locked, ...).
      context: new HttpContext().set(HANDLES_OWN_ERRORS, true),
    };
  }
}
