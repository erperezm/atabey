import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';

import { CurrentUser, Session } from '../../core/auth/session';
import { translocoTesting } from '../../../testing/transloco-testing';
import { RateBanner } from './rate-banner';

const user: CurrentUser = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: null,
  projects: [{ id: 1, name: 'Cibao', role: 'admin' }],
};

describe('RateBanner', () => {
  let http: HttpTestingController;

  async function open(missing: boolean, permissions: string[]) {
    TestBed.configureTestingModule({
      imports: [RateBanner, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([{ path: 'projects/:id', children: [] }]),
      ],
    });
    http = TestBed.inject(HttpTestingController);
    const restored = TestBed.inject(Session).restore();
    http.expectOne('api/user').flush(user);
    await restored;
    await TestBed.inject(Router).navigateByUrl('/projects/1');

    const fixture = TestBed.createComponent(RateBanner);
    fixture.detectChanges();
    await fixture.whenStable();
    http
      .expectOne('api/projects/1/exchange-rates/today')
      .flush({ date: '2026-12-08', rate: missing ? null : '58.000000', missing });
    http.expectOne('api/projects/1').flush({ permissions });
    await fixture.whenStable();
    fixture.detectChanges();
    return fixture.nativeElement as HTMLElement;
  }

  afterEach(() => http.verify());

  it('warns everyone while today’s rate is missing', async () => {
    const root = await open(true, []);

    expect(root.querySelector('[role="status"]')).not.toBeNull();
    expect(root.querySelector('a')).toBeNull();
  });

  it('gives whoever may set the rate a link to do it', async () => {
    const root = await open(true, ['exchange_rate.set']);

    expect(root.querySelector('a[href="/projects/1/exchange-rates"]')).not.toBeNull();
  });

  it('shows nothing when the rate is set', async () => {
    const root = await open(false, ['exchange_rate.set']);

    expect(root.querySelector('[role="status"]')).toBeNull();
  });
});
