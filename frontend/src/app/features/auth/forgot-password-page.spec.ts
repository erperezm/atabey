import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ForgotPasswordPage } from './forgot-password-page';

describe('ForgotPasswordPage', () => {
  let fixture: ComponentFixture<ForgotPasswordPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [ForgotPasswordPage, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ForgotPasswordPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  function type(value: string) {
    const input = root().querySelector<HTMLInputElement>('#forgot-email')!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
  }

  function submit() {
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  it('does not call the server without a valid email', () => {
    type('not-an-email');

    submit();

    http.expectNone('sanctum/csrf-cookie');
  });

  it('asks for the link and says it is on its way', () => {
    type('ana@example.com');

    submit();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    http.expectOne('api/forgot-password').flush(null, { status: 204, statusText: 'No Content' });
    fixture.detectChanges();

    expect(root().querySelector('[role="status"]')?.textContent).toContain('on its way');
    expect(root().querySelector('form')).toBeNull();
  });

  it('says so when the link could not be requested', () => {
    type('ana@example.com');

    submit();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    http.expectOne('api/forgot-password').flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
