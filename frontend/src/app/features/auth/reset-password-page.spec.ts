import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ResetPasswordPage } from './reset-password-page';

describe('ResetPasswordPage', () => {
  let fixture: ComponentFixture<ResetPasswordPage>;
  let http: HttpTestingController;
  let router: Router;
  const root = () => fixture.nativeElement as HTMLElement;

  function open(params: Record<string, string> = { token: 't0k', email: 'ana@example.com' }) {
    TestBed.configureTestingModule({
      imports: [ResetPasswordPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { queryParamMap: convertToParamMap(params) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
    vi.spyOn(router, 'navigateByUrl').mockResolvedValue(true);
    fixture = TestBed.createComponent(ResetPasswordPage);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  function type(id: string, value: string) {
    const input = root().querySelector<HTMLInputElement>(`#${id}`)!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
  }

  function submit() {
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  it('sends the token and email of the link with the new password, then goes to sign in', () => {
    open();
    type('reset-password', 'new-password-2');
    type('reset-confirmation', 'new-password-2');

    submit();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    const request = http.expectOne('api/reset-password');
    expect(request.request.body).toEqual({
      token: 't0k',
      email: 'ana@example.com',
      password: 'new-password-2',
      password_confirmation: 'new-password-2',
    });
    request.flush(null, { status: 204, statusText: 'No Content' });

    expect(router.navigateByUrl).toHaveBeenCalledWith('/login');
  });

  it('does not send a short password or two different ones', () => {
    open();
    type('reset-password', 'short');
    type('reset-confirmation', 'short');
    submit();

    type('reset-password', 'new-password-2');
    type('reset-confirmation', 'new-password-3');
    submit();

    http.expectNone('sanctum/csrf-cookie');
    expect(root().querySelector('[role="alert"]')?.textContent).toContain('not the same');
  });

  it('shows what the server refused, such as an expired link', () => {
    open();
    type('reset-password', 'new-password-2');
    type('reset-confirmation', 'new-password-2');

    submit();
    http.expectOne('sanctum/csrf-cookie').flush(null);
    http
      .expectOne('api/reset-password')
      .flush(
        { errors: { email: ['The link is no longer valid.'] } },
        { status: 422, statusText: 'Invalid' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('no longer valid');
    expect(router.navigateByUrl).not.toHaveBeenCalled();
  });

  it('explains an incomplete link instead of showing a useless form', () => {
    open({});

    expect(root().querySelector('form')).toBeNull();
    expect(root().querySelector('[role="alert"]')).not.toBeNull();
    expect(root().querySelector('a[href="/forgot-password"]')).not.toBeNull();
  });
});
