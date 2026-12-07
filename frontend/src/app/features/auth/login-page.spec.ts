import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { LoginPage } from './login-page';

describe('LoginPage', () => {
  let fixture: ComponentFixture<LoginPage>;
  let http: HttpTestingController;
  let router: Router;

  const root = () => fixture.nativeElement as HTMLElement;

  function open(returnUrl: string | null = null) {
    TestBed.configureTestingModule({
      imports: [LoginPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: { queryParamMap: convertToParamMap(returnUrl ? { returnUrl } : {}) },
          },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
    vi.spyOn(router, 'navigateByUrl').mockResolvedValue(true);
    fixture = TestBed.createComponent(LoginPage);
    fixture.detectChanges();
  }

  function type(selector: string, value: string): void {
    const input = root().querySelector<HTMLInputElement>(selector)!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
  }

  function submit(): void {
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  function signIn() {
    type('#login-email', 'ana@example.com');
    type('#login-password', 'secret-pass');
    submit();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    return http.expectOne('api/login');
  }

  afterEach(() => http.verify());

  it('does not call the server until both fields are filled in', () => {
    open();

    submit();

    http.expectNone('sanctum/csrf-cookie');
    expect(router.navigateByUrl).not.toHaveBeenCalled();
  });

  it('signs in and goes to the home screen', () => {
    open();

    signIn().flush({
      id: 1,
      name: 'Ana',
      email: 'ana@example.com',
      language: null,
      is_platform_admin: false,
      last_project_id: null,
      projects: [],
    });

    expect(router.navigateByUrl).toHaveBeenCalledWith('/');
  });

  it('goes back to the page that asked for the sign-in', () => {
    open('/admin/error-log');

    signIn().flush({
      id: 1,
      name: 'Ana',
      email: 'ana@example.com',
      language: null,
      is_platform_admin: true,
      last_project_id: null,
      projects: [],
    });

    expect(router.navigateByUrl).toHaveBeenCalledWith('/admin/error-log');
  });

  it.each(['https://evil.example/', '//evil.example/', 'javascript:alert(1)'])(
    'never follows a return address that leaves the app (%s)',
    (bad) => {
      open(bad);

      signIn().flush({
        id: 1,
        name: 'Ana',
        email: 'ana@example.com',
        language: null,
        is_platform_admin: false,
        last_project_id: null,
        projects: [],
      });

      expect(router.navigateByUrl).toHaveBeenCalledWith('/');
    },
  );

  it('shows the server message and clears the password when the details are wrong', () => {
    open();

    signIn().flush(
      { message: 'x', errors: { email: ['The email or password is not correct.'] } },
      { status: 422, statusText: 'Unprocessable' },
    );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('not correct');
    expect(root().querySelector<HTMLInputElement>('#login-password')!.value).toBe('');
    expect(router.navigateByUrl).not.toHaveBeenCalled();
  });

  it('shows the lockout message', () => {
    open();

    signIn().flush(
      { message: 'x', errors: { email: ['Too many sign-in attempts. Try again in 42 seconds.'] } },
      { status: 429, statusText: 'Too Many Requests' },
    );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('42 seconds');
  });

  it('shows a generic message when the server fails', () => {
    open();

    signIn().flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('could not sign you in');
  });
});
