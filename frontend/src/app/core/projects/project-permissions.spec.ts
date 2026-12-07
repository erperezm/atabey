import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Component, signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';

import { CurrentUser, Session } from '../auth/session';
import { CanDirective } from './can.directive';
import { ProjectPermissions } from './project-permissions';

const user: CurrentUser = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: null,
  projects: [
    { id: 1, name: 'Cibao', role: 'admin' },
    { id: 2, name: 'Norte', role: 'viewer' },
  ],
};

@Component({
  imports: [CanDirective],
  template: `<button *appCan="permission()">Delete</button>`,
})
class Host {
  readonly permission = signal('products.delete');
}

describe('ProjectPermissions', () => {
  let http: HttpTestingController;
  let router: Router;

  beforeEach(async () => {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([{ path: 'projects/:id', children: [] }]),
      ],
    });
    http = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
    const restored = TestBed.inject(Session).restore();
    http.expectOne('api/user').flush(user);
    await restored;
    await router.navigateByUrl('/projects/1');
  });

  afterEach(() => http.verify());

  async function settle(): Promise<void> {
    TestBed.tick();
    await Promise.resolve();
  }

  it('grants nothing until the project answers', async () => {
    const permissions = TestBed.inject(ProjectPermissions);
    await settle();

    expect(permissions.can('products.delete')).toBe(false);
    http.expectOne('api/projects/1').flush({ permissions: ['products.delete'] });
    expect(permissions.can('products.delete')).toBe(true);
    expect(permissions.can('products.create')).toBe(false);
  });

  it('forgets the rights of the previous project when another one is opened', async () => {
    const permissions = TestBed.inject(ProjectPermissions);
    await settle();
    http.expectOne('api/projects/1').flush({ permissions: ['products.delete'] });

    await router.navigateByUrl('/projects/2');
    await settle();

    expect(permissions.can('products.delete')).toBe(false);
    http.expectOne('api/projects/2').flush({ permissions: ['products.view'] });
    expect(permissions.can('products.view')).toBe(true);
  });

  it('grants nothing when the project cannot be loaded', async () => {
    const permissions = TestBed.inject(ProjectPermissions);
    await settle();
    http.expectOne('api/projects/1').flush('no', { status: 403, statusText: 'Forbidden' });

    expect(permissions.all()).toEqual([]);
  });

  it('shows an element only while the permission is granted', async () => {
    const fixture = TestBed.createComponent(Host);
    fixture.detectChanges();
    await settle();
    http.expectOne('api/projects/1').flush({ permissions: ['products.delete'] });
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('button')).not.toBeNull();

    fixture.componentInstance.permission.set('products.create');
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('button')).toBeNull();
  });
});
