import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

import { environment } from '../../../environments/environment';

/** Query-string values accepted by {@link ApiClient.get}. Null and undefined are skipped. */
export type QueryParams = Record<string, string | number | boolean | null | undefined>;

/**
 * Thin wrapper around `HttpClient` for the Atabey REST API.
 *
 * It only knows the API base URL; authentication (cookie session), CSRF handling and error
 * reactions are cross-cutting concerns handled by the HTTP interceptors, so feature code
 * never repeats them.
 */
@Injectable({ providedIn: 'root' })
export class ApiClient {
  private readonly http = inject(HttpClient);

  get<T>(path: string, query?: QueryParams): Observable<T> {
    return this.http.get<T>(this.url(path), { params: this.toParams(query) });
  }

  post<T>(path: string, body: unknown = {}): Observable<T> {
    return this.http.post<T>(this.url(path), body);
  }

  put<T>(path: string, body: unknown = {}): Observable<T> {
    return this.http.put<T>(this.url(path), body);
  }

  patch<T>(path: string, body: unknown = {}): Observable<T> {
    return this.http.patch<T>(this.url(path), body);
  }

  delete<T>(path: string): Observable<T> {
    return this.http.delete<T>(this.url(path));
  }

  /**
   * Joins the API prefix and a path, tolerating a missing or duplicated slash. Public so that
   * an `<img src>` can point at an endpoint that answers with a picture.
   */
  url(path: string): string {
    return `${environment.apiBaseUrl}/${path.replace(/^\/+/, '')}`;
  }

  private toParams(query?: QueryParams): HttpParams {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(query ?? {})) {
      if (value !== null && value !== undefined) {
        params = params.set(key, String(value));
      }
    }
    return params;
  }
}
