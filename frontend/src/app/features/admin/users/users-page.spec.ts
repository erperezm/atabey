import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../../testing/transloco-testing';
import { AdminUser } from './users-api';
import { UsersPage } from './users-page';

const user = (over: Partial<AdminUser> = {}): AdminUser => ({
  id: 2,
  name: 'Ana',
  email: 'ana@example.com',
  is_active: true,
  is_platform_admin: false,
  projects_count: 1,
  ...over,
});

describe('UsersPage', () => {
  let fixture: ComponentFixture<UsersPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  function open(list: AdminUser[] = [user()]) {
    TestBed.configureTestingModule({
      imports: [UsersPage, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting(), MessageService],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(UsersPage);
    fixture.detectChanges();
    http.expectOne('api/admin/users').flush(list);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the users with their project count', () => {
    open([user(), user({ id: 3, name: 'Luis', projects_count: 4 })]);

    const text = root().querySelector('tbody')?.textContent ?? '';
    expect(text).toContain('Ana');
    expect(text).toContain('Luis');
    expect(root().querySelectorAll('tbody tr').length).toBe(2);
  });

  it('deactivates an active user and reloads the list', () => {
    open();

    (root().querySelector('tbody button') as HTMLButtonElement).click();
    http.expectOne('api/admin/users/2/deactivate').flush(user({ is_active: false }));
    http.expectOne('api/admin/users').flush([user({ is_active: false })]);
    fixture.detectChanges();

    expect(root().querySelector('tr.inactive')).not.toBeNull();
    expect(root().querySelector('tbody button')?.textContent).toContain('Reactivate');
  });

  it('reactivates an inactive user', () => {
    open([user({ is_active: false })]);

    (root().querySelector('tbody button') as HTMLButtonElement).click();

    http.expectOne('api/admin/users/2/activate').flush(user());
    http.expectOne('api/admin/users').flush([user()]);
  });

  it('shows an error when the list cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [UsersPage, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting(), MessageService],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(UsersPage);
    fixture.detectChanges();
    http.expectOne('api/admin/users').flush('x', { status: 500, statusText: 'Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
