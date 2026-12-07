import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';

import { CurrentUser, Session } from '../auth/session';
import { ActiveProject, projectIdFromUrl } from './active-project';

const user = (lastProject: number | null): CurrentUser => ({
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: lastProject,
  projects: [
    { id: 1, name: 'Cibao', role: 'admin' },
    { id: 2, name: 'Norte', role: 'viewer' },
  ],
});

describe('projectIdFromUrl', () => {
  it('reads the project of a project address only', () => {
    expect(projectIdFromUrl('/projects/12')).toBe(12);
    expect(projectIdFromUrl('/projects/12/members')).toBe(12);
    expect(projectIdFromUrl('/projects/12?x=1')).toBe(12);
    expect(projectIdFromUrl('/projects')).toBeNull();
    expect(projectIdFromUrl('/profile')).toBeNull();
    expect(projectIdFromUrl('/admin/projects/12')).toBeNull();
  });
});

describe('ActiveProject', () => {
  async function setup(lastProject: number | null) {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([
          { path: 'projects/:id', children: [] },
          { path: 'projects/:id/members', children: [] },
          { path: 'profile', children: [] },
        ]),
      ],
    });
    const restored = TestBed.inject(Session).restore();
    TestBed.inject(HttpTestingController).expectOne('api/user').flush(user(lastProject));
    await restored;
    return { active: TestBed.inject(ActiveProject), router: TestBed.inject(Router) };
  }

  it('starts with the project the user worked in last', async () => {
    const { active } = await setup(2);

    expect(active.project()?.name).toBe('Norte');
  });

  it('has none when the user never worked in one', async () => {
    const { active } = await setup(null);

    expect(active.project()).toBeNull();
  });

  it('follows the address and keeps the last one on screens outside a project', async () => {
    const { active, router } = await setup(1);

    await router.navigateByUrl('/projects/2/members');
    expect(active.project()?.name).toBe('Norte');

    await router.navigateByUrl('/profile');
    expect(active.project()?.name).toBe('Norte');
  });

  it('ignores a project the user does not belong to', async () => {
    const { active, router } = await setup(1);

    await router.navigateByUrl('/projects/99');

    expect(active.project()).toBeNull();
  });

  it('switches by going to the other project start page', async () => {
    const { active, router } = await setup(1);
    vi.spyOn(router, 'navigateByUrl').mockResolvedValue(true);

    active.switchTo(2);

    expect(router.navigateByUrl).toHaveBeenCalledWith('/projects/2');
  });
});
