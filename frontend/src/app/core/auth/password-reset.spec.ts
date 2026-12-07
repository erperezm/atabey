import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';

import { PasswordReset } from './password-reset';

describe('PasswordReset', () => {
  let http: HttpTestingController;
  let service: PasswordReset;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
    service = TestBed.inject(PasswordReset);
  });

  afterEach(() => http.verify());

  it('asks for the CSRF cookie and then for the link', () => {
    service.requestLink('ana@example.com').subscribe();

    http.expectOne('sanctum/csrf-cookie').flush(null);
    const request = http.expectOne('api/forgot-password');
    expect(request.request.method).toBe('POST');
    expect(request.request.body).toEqual({ email: 'ana@example.com' });
    request.flush(null, { status: 204, statusText: 'No Content' });
  });

  it('sends the token, the email and the new password typed twice', () => {
    service
      .reset({
        token: 't0k',
        email: 'ana@example.com',
        password: 'new-pass-1',
        passwordConfirmation: 'new-pass-1',
      })
      .subscribe();

    http.expectOne('sanctum/csrf-cookie').flush(null);
    const request = http.expectOne('api/reset-password');
    expect(request.request.body).toEqual({
      token: 't0k',
      email: 'ana@example.com',
      password: 'new-pass-1',
      password_confirmation: 'new-pass-1',
    });
    request.flush(null, { status: 204, statusText: 'No Content' });
  });
});
