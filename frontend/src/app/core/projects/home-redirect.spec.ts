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

import { CurrentUser } from '../auth/session';
import { homeRedirectGuard } from './home-redirect';

const user = (lastProject: number | null, ids: number[]): CurrentUser => ({
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: lastProject,
  projects: ids.map((id) => ({ id, name: `P${id}`, role: 'operator' as const })),
});

describe('homeRedirectGuard', () => {
  async function run(answer: CurrentUser) {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    const result = TestBed.runInInjectionContext(() =>
      homeRedirectGuard({} as ActivatedRouteSnapshot, {} as RouterStateSnapshot),
    ) as Promise<boolean | UrlTree>;
    TestBed.inject(HttpTestingController).expectOne('api/user').flush(answer);
    const outcome = await result;
    return outcome === true ? true : TestBed.inject(Router).serializeUrl(outcome as UrlTree);
  }

  it('opens the project the user worked in last', async () => {
    expect(await run(user(3, [1, 3]))).toBe('/projects/3');
  });

  it('falls back to the first project when the last one is gone', async () => {
    expect(await run(user(9, [4, 5]))).toBe('/projects/4');
  });

  it('opens the first project of someone who never opened one', async () => {
    expect(await run(user(null, [7]))).toBe('/projects/7');
  });

  it('keeps someone without projects on the welcome screen', async () => {
    expect(await run(user(null, []))).toBe(true);
  });
});
