import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { CurrentUser, Session } from '../../core/auth/session';
import { Language } from '../../core/i18n/language';
import { ProfilePage } from './profile-page';

describe('ProfilePage', () => {
  let fixture: ComponentFixture<ProfilePage>;
  let http: HttpTestingController;

  const ana: CurrentUser = {
    id: 1,
    name: 'Ana',
    email: 'ana@example.com',
    language: null,
    is_platform_admin: false,
    last_project_id: null,
    projects: [],
  };
  const root = () => fixture.nativeElement as HTMLElement;
  const input = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;

  async function open(user: CurrentUser = ana) {
    localStorage.clear();
    TestBed.configureTestingModule({
      imports: [ProfilePage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
      ],
    });
    http = TestBed.inject(HttpTestingController);
    const restored = TestBed.inject(Session).restore();
    http.expectOne('api/user').flush(user);
    await restored;
    fixture = TestBed.createComponent(ProfilePage);
    fixture.detectChanges();
  }

  afterEach(() => localStorage.clear());

  function submit() {
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  it('shows the name, the read-only email and the language in use', async () => {
    await open();

    expect(input('profile-name').value).toBe('Ana');
    expect(input('profile-email').value).toBe('ana@example.com');
    expect(input('profile-email').readOnly).toBe(true);
    expect((input('profile-language') as unknown as HTMLSelectElement).value).toBe('en');
  });

  it('starts on the saved language', async () => {
    await open({ ...ana, language: 'es' });

    expect((input('profile-language') as unknown as HTMLSelectElement).value).toBe('es');
  });

  it('saves the name and the language, and switches the app to it', async () => {
    await open();
    input('profile-name').value = ' Ana María ';
    input('profile-name').dispatchEvent(new Event('input'));
    const select = input('profile-language') as unknown as HTMLSelectElement;
    select.value = 'es';
    select.dispatchEvent(new Event('change'));

    submit();

    const request = http.expectOne('api/profile');
    expect(request.request.method).toBe('PATCH');
    expect(request.request.body).toEqual({ name: 'Ana María', language: 'es' });
    request.flush({ ...ana, name: 'Ana María', language: 'es' });

    expect(TestBed.inject(Session).user()?.name).toBe('Ana María');
    expect(TestBed.inject(Language).current()).toBe('es');
  });

  it('does not send an empty name', async () => {
    await open();
    input('profile-name').value = '';
    input('profile-name').dispatchEvent(new Event('input'));

    submit();

    http.expectNone('api/profile');
  });

  it('shows what the server refused', async () => {
    await open();

    submit();
    http
      .expectOne('api/profile')
      .flush(
        { errors: { name: ['The name is too long.'] } },
        { status: 422, statusText: 'Invalid' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('The name is too long.');
  });
});
