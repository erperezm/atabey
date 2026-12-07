import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Session } from '../../core/auth/session';
import { Language } from '../../core/i18n/language';
import { LanguageSwitcher } from './language-switcher';

describe('LanguageSwitcher', () => {
  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [LanguageSwitcher, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    }).compileComponents();
  });

  afterEach(() => localStorage.clear());

  it('shows one button per language with English pressed by default', () => {
    const fixture = TestBed.createComponent(LanguageSwitcher);
    fixture.detectChanges();

    const buttons = [...(fixture.nativeElement as HTMLElement).querySelectorAll('button')];
    expect(buttons.map((b) => b.textContent?.trim())).toEqual(['EN', 'ES']);
    expect(buttons.map((b) => b.getAttribute('aria-pressed'))).toEqual(['true', 'false']);
  });

  it('switches the language when a button is clicked', () => {
    const fixture = TestBed.createComponent(LanguageSwitcher);
    fixture.detectChanges();

    const spanish = (fixture.nativeElement as HTMLElement).querySelectorAll('button')[1];
    spanish.click();
    fixture.detectChanges();

    expect(TestBed.inject(Language).current()).toBe('es');
    expect(spanish.getAttribute('aria-pressed')).toBe('true');
  });

  it('saves the choice in the profile when someone is signed in', async () => {
    const http = TestBed.inject(HttpTestingController);
    const restored = TestBed.inject(Session).restore();
    http.expectOne('api/user').flush({
      id: 1,
      name: 'Ana',
      email: 'ana@example.com',
      language: null,
      is_platform_admin: false,
      last_project_id: null,
      projects: [],
    });
    await restored;
    const fixture = TestBed.createComponent(LanguageSwitcher);
    fixture.detectChanges();

    (fixture.nativeElement as HTMLElement).querySelectorAll('button')[1].click();

    const request = http.expectOne('api/profile');
    expect(request.request.body).toEqual({ language: 'es' });
  });

  it('only remembers the choice in the browser when nobody is signed in', () => {
    const http = TestBed.inject(HttpTestingController);
    const fixture = TestBed.createComponent(LanguageSwitcher);
    fixture.detectChanges();

    (fixture.nativeElement as HTMLElement).querySelectorAll('button')[1].click();

    http.expectNone('api/profile');
  });
});
