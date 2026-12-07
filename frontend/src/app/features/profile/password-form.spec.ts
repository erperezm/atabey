import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { PasswordForm } from './password-form';

describe('PasswordForm', () => {
  let fixture: ComponentFixture<PasswordForm>;
  let http: HttpTestingController;

  const root = () => fixture.nativeElement as HTMLElement;
  const input = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;

  function type(id: string, value: string) {
    input(id).value = value;
    input(id).dispatchEvent(new Event('input'));
  }

  function fill(current = 'old-password-1', password = 'new-password-2', repeat = password) {
    type('password-current', current);
    type('password-new', password);
    type('password-confirmation', repeat);
  }

  function submit() {
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [PasswordForm, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(PasswordForm);
    fixture.detectChanges();
  });

  it('sends the current and the new password and clears the form', () => {
    fill();

    submit();

    const request = http.expectOne('api/profile/password');
    expect(request.request.method).toBe('PUT');
    expect(request.request.body).toEqual({
      current_password: 'old-password-1',
      password: 'new-password-2',
      password_confirmation: 'new-password-2',
    });
    request.flush(null, { status: 204, statusText: 'No Content' });
    fixture.detectChanges();

    expect(input('password-new').value).toBe('');
    expect(root().querySelector('[role="alert"]')).toBeNull();
  });

  it('does not send a password that is too short', () => {
    fill('old-password-1', 'short');

    submit();

    http.expectNone('api/profile/password');
  });

  it('does not send two different new passwords and says so', () => {
    fill('old-password-1', 'new-password-2', 'new-password-3');

    submit();

    http.expectNone('api/profile/password');
    expect(root().querySelector('[role="alert"]')?.textContent).toContain('not the same');
  });

  it('shows what the server refused and keeps what was typed', () => {
    fill();

    submit();
    http
      .expectOne('api/profile/password')
      .flush(
        { errors: { current_password: ['The password is incorrect.'] } },
        { status: 422, statusText: 'Invalid' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain(
      'The password is incorrect.',
    );
    expect(input('password-new').value).toBe('new-password-2');
  });
});
