import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import {
  ActivatedRouteSnapshot,
  Router,
  RouterStateSnapshot,
  UrlTree,
  provideRouter,
} from '@angular/router';

import { authGuard, guestGuard, platformAdminGuard } from './guards';
import { CurrentUser } from './session';

const user = (admin: boolean): CurrentUser => ({
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: admin,
  last_project_id: null,
  projects: [],
});

describe('guards', () => {
  let http: HttpTestingController;
  let router: Router;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    http = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
  });

  async function run(guard: typeof authGuard, answer: CurrentUser | null, url = '/projects') {
    const result = TestBed.runInInjectionContext(() =>
      guard({} as ActivatedRouteSnapshot, { url } as RouterStateSnapshot),
    );
    const request = http.expectOne('api/user');
    if (answer) {
      request.flush(answer);
    } else {
      request.flush({}, { status: 401, statusText: 'Unauthorized' });
    }
    return result as Promise<boolean | UrlTree>;
  }

  it('lets a signed-in user in', async () => {
    expect(await run(authGuard, user(false))).toBe(true);
  });

  it('sends a visitor to the sign-in screen and remembers where they wanted to go', async () => {
    const result = (await run(authGuard, null, '/admin/error-log')) as UrlTree;

    expect(router.serializeUrl(result)).toBe('/login?returnUrl=%2Fadmin%2Ferror-log');
  });

  it('keeps a signed-in user away from the sign-in screen', async () => {
    const result = (await run(guestGuard, user(false))) as UrlTree;

    expect(router.serializeUrl(result)).toBe('/');
  });

  it('shows the sign-in screen to a visitor', async () => {
    expect(await run(guestGuard, null)).toBe(true);
  });

  it('opens platform screens to the platform administrator only', async () => {
    expect(await run(platformAdminGuard, user(true))).toBe(true);
  });

  it('sends everyone else home from platform screens', async () => {
    const result = (await run(platformAdminGuard, user(false))) as UrlTree;

    expect(router.serializeUrl(result)).toBe('/');
  });
});
