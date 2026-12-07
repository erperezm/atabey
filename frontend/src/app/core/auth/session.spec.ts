import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';

import { SessionEvents } from '../http/session-events';
import { CurrentUser, Session } from './session';

const ana: CurrentUser = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 7,
  projects: [{ id: 7, name: 'Cibao', role: 'admin' }],
};

describe('Session', () => {
  let session: Session;
  let http: HttpTestingController;
  let router: Router;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    session = TestBed.inject(Session);
    http = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
    vi.spyOn(router, 'navigate').mockResolvedValue(true);
  });

  afterEach(() => http.verify());

  it('restores the signed-in user from the cookie session, asking only once', async () => {
    const first = session.restore();
    http.expectOne('api/user').flush(ana);
    expect(await first).toEqual(ana);
    expect(session.user()).toEqual(ana);

    expect(await session.restore()).toEqual(ana);
    http.expectNone('api/user');
  });

  it('treats a 401 on restore as nobody signed in', async () => {
    const restored = session.restore();
    http.expectOne('api/user').flush({}, { status: 401, statusText: 'Unauthorized' });

    expect(await restored).toBeNull();
    expect(session.user()).toBeNull();
  });

  it('asks for the CSRF cookie before signing in, then keeps the user', () => {
    let signedIn: CurrentUser | undefined;
    session.login('ana@example.com', 'secret-pass').subscribe((user) => (signedIn = user));

    http.expectOne('sanctum/csrf-cookie').flush(null);
    const login = http.expectOne('api/login');
    expect(login.request.method).toBe('POST');
    expect(login.request.body).toEqual({ email: 'ana@example.com', password: 'secret-pass' });
    login.flush(ana);

    expect(signedIn).toEqual(ana);
    expect(session.user()).toEqual(ana);
  });

  it('does not keep a user when the sign-in fails', () => {
    let status = 0;
    session.login('ana@example.com', 'wrong').subscribe({ error: (e) => (status = e.status) });

    http.expectOne('sanctum/csrf-cookie').flush(null);
    http
      .expectOne('api/login')
      .flush({ errors: { email: ['no'] } }, { status: 422, statusText: 'Unprocessable' });

    expect(status).toBe(422);
    expect(session.user()).toBeNull();
  });

  it('signs out: forgets the user and goes to the sign-in screen', () => {
    session.login('ana@example.com', 'secret-pass').subscribe();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    http.expectOne('api/login').flush(ana);

    session.logout().subscribe();
    http.expectOne('api/logout').flush(null, { status: 204, statusText: 'No Content' });

    expect(session.user()).toBeNull();
    expect(router.navigate).toHaveBeenCalledWith(['/login']);
  });

  it('does not answer with the old user after signing out', async () => {
    session.login('ana@example.com', 'secret-pass').subscribe();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    http.expectOne('api/login').flush(ana);

    session.logout().subscribe();
    http.expectOne('api/logout').flush(null, { status: 204, statusText: 'No Content' });

    expect(await session.restore()).toBeNull();
  });

  it('updates the profile and keeps the answer as the current user', () => {
    session.login('ana@example.com', 'secret-pass').subscribe();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    http.expectOne('api/login').flush(ana);

    session.updateProfile({ name: 'Ana María', language: 'es' }).subscribe();
    const request = http.expectOne('api/profile');
    expect(request.request.method).toBe('PATCH');
    expect(request.request.body).toEqual({ name: 'Ana María', language: 'es' });
    request.flush({ ...ana, name: 'Ana María', language: 'es' });

    expect(session.user()?.name).toBe('Ana María');
    expect(session.user()?.language).toBe('es');
  });

  it('changes the password with the current one and keeps the user signed in', () => {
    session.login('ana@example.com', 'secret-pass').subscribe();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    http.expectOne('api/login').flush(ana);

    session.changePassword('secret-pass', 'another-pass-1', 'another-pass-1').subscribe();
    const request = http.expectOne('api/profile/password');
    expect(request.request.method).toBe('PUT');
    expect(request.request.body).toEqual({
      current_password: 'secret-pass',
      password: 'another-pass-1',
      password_confirmation: 'another-pass-1',
    });
    request.flush(null, { status: 204, statusText: 'No Content' });

    expect(session.user()).not.toBeNull();
  });

  it('forgets the user even when the server cannot be reached on sign-out', () => {
    session.login('ana@example.com', 'secret-pass').subscribe();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    http.expectOne('api/login').flush(ana);

    session.logout().subscribe({ error: () => undefined });
    http.expectOne('api/logout').error(new ProgressEvent('error'));

    expect(session.user()).toBeNull();
  });

  it('sends a signed-in user to the sign-in screen when the session expires', () => {
    session.login('ana@example.com', 'secret-pass').subscribe();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    http.expectOne('api/login').flush(ana);

    TestBed.inject(SessionEvents).notifyExpired();

    expect(session.user()).toBeNull();
    expect(router.navigate).toHaveBeenCalledWith(['/login'], expect.anything());
  });

  it('ignores a 401 when nobody was signed in', () => {
    TestBed.inject(SessionEvents).notifyExpired();

    expect(router.navigate).not.toHaveBeenCalled();
  });
});
