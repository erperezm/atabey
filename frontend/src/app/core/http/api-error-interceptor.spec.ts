import {
  HttpClient,
  HttpContext,
  HttpErrorResponse,
  provideHttpClient,
  withInterceptors,
} from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { MessageService } from 'primeng/api';
import type { Mock, MockInstance } from 'vitest';

import { translocoTesting } from '../../../testing/transloco-testing';
import { environment } from '../../../environments/environment';
import { Notifier } from '../notifications/notifier';
import { HANDLES_OWN_ERRORS, apiErrorInterceptor } from './api-error-interceptor';
import { SessionEvents } from './session-events';

describe('apiErrorInterceptor', () => {
  let client: HttpClient;
  let http: HttpTestingController;
  let expired: Mock<() => void>;
  let notifierError: MockInstance<(detail: string) => void>;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [translocoTesting],
      providers: [
        provideHttpClient(withInterceptors([apiErrorInterceptor])),
        provideHttpClientTesting(),
        MessageService,
      ],
    });
    client = TestBed.inject(HttpClient);
    http = TestBed.inject(HttpTestingController);
    expired = vi.fn<() => void>();
    TestBed.inject(SessionEvents).expired$.subscribe(expired);
    notifierError = vi.spyOn(TestBed.inject(Notifier), 'error');
  });

  afterEach(() => http.verify());

  it('announces an expired session on 401 and still fails the request', () => {
    let error: HttpErrorResponse | undefined;
    client.get('api/x').subscribe({ error: (e) => (error = e) });

    http.expectOne('api/x').flush({}, { status: 401, statusText: 'Unauthorized' });

    expect(expired).toHaveBeenCalledTimes(1);
    expect(error?.status).toBe(401);
  });

  it('shows a message on 403 and still fails the request', () => {
    let error: HttpErrorResponse | undefined;
    client.get('api/x').subscribe({ error: (e) => (error = e) });

    http.expectOne('api/x').flush({}, { status: 403, statusText: 'Forbidden' });

    expect(notifierError).toHaveBeenCalledTimes(1);
    expect(error?.status).toBe(403);
  });

  it('does not show the 403 message when the request handles its own errors', () => {
    let error: HttpErrorResponse | undefined;
    client
      .get('api/x', { context: new HttpContext().set(HANDLES_OWN_ERRORS, true) })
      .subscribe({ error: (e) => (error = e) });

    http.expectOne('api/x').flush({}, { status: 403, statusText: 'Forbidden' });

    expect(notifierError).not.toHaveBeenCalled();
    expect(error?.status).toBe(403);
  });

  it('refreshes the CSRF cookie on 419 and replays the request once', () => {
    let result: unknown;
    client.post('api/x', { a: 1 }).subscribe((r) => (result = r));

    http.expectOne('api/x').flush({}, { status: 419, statusText: 'Page Expired' });
    http.expectOne(environment.csrfCookieUrl).flush({});
    const replay = http.expectOne('api/x');
    expect(replay.request.body).toEqual({ a: 1 });
    replay.flush({ ok: true });

    expect(result).toEqual({ ok: true });
  });

  it('does not replay a request twice when 419 persists', () => {
    let error: HttpErrorResponse | undefined;
    client.post('api/x', {}).subscribe({ error: (e) => (error = e) });

    http.expectOne('api/x').flush({}, { status: 419, statusText: 'Page Expired' });
    http.expectOne(environment.csrfCookieUrl).flush({});
    http.expectOne('api/x').flush({}, { status: 419, statusText: 'Page Expired' });

    expect(error?.status).toBe(419);
  });

  it('lets other errors through untouched', () => {
    let error: HttpErrorResponse | undefined;
    client.get('api/x').subscribe({ error: (e) => (error = e) });

    http.expectOne('api/x').flush({}, { status: 422, statusText: 'Unprocessable' });

    expect(error?.status).toBe(422);
    expect(expired).not.toHaveBeenCalled();
    expect(notifierError).not.toHaveBeenCalled();
  });
});
