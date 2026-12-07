import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Member } from './members-api';
import { MembersPage } from './members-page';

const ana: Member = {
  user_id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  role: 'admin',
  is_active: true,
};
const bea: Member = {
  user_id: 2,
  name: 'Bea',
  email: 'bea@example.com',
  role: 'viewer',
  is_active: true,
};

describe('MembersPage', () => {
  let fixture: ComponentFixture<MembersPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;

  function open(list: Member[] = [ana, bea]) {
    TestBed.configureTestingModule({
      imports: [MembersPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(MembersPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/members').flush(list);
    fixture.detectChanges();
  }

  function type(id: string, value: string) {
    field(id).value = value;
    field(id).dispatchEvent(new Event('input'));
  }

  function submit() {
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the members with their role', () => {
    open();

    const rows = root().querySelectorAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].textContent).toContain('Ana');
    expect((rows[1].querySelector('select') as HTMLSelectElement).value).toBe('viewer');
  });

  it('changes a role and reloads', () => {
    open();
    const select = root().querySelectorAll<HTMLSelectElement>('tbody select')[1];

    select.value = 'operator';
    select.dispatchEvent(new Event('change'));

    const request = http.expectOne('api/projects/4/members/2');
    expect(request.request.body).toEqual({ role: 'operator' });
    request.flush({ ...bea, role: 'operator' });
    http.expectOne('api/projects/4/members').flush([ana, { ...bea, role: 'operator' }]);
  });

  it('puts the selector back when the server refuses a role change', () => {
    open();
    const select = root().querySelectorAll<HTMLSelectElement>('tbody select')[0];

    select.value = 'viewer';
    select.dispatchEvent(new Event('change'));
    http
      .expectOne('api/projects/4/members/1')
      .flush(
        { errors: { role: ['A project needs at least one admin.'] } },
        { status: 422, statusText: 'Invalid' },
      );

    http.expectOne('api/projects/4/members').flush([ana, bea]);
  });

  it('adds an existing user with just an email and a role', () => {
    open();
    type('member-email', 'carlos@example.com');

    submit();

    const request = http.expectOne('api/projects/4/members');
    expect(request.request.method).toBe('POST');
    expect(request.request.body).toEqual({ email: 'carlos@example.com', role: 'operator' });
    request.flush({});
    http.expectOne('api/projects/4/members').flush([ana, bea]);
  });

  it('adds a new user with a name and a first password', () => {
    open();
    type('member-email', 'new@example.com');
    type('member-name', ' Nuevo ');
    type('member-password', 'first-pass-1');

    submit();

    const request = http.expectOne('api/projects/4/members');
    expect(request.request.body).toEqual({
      email: 'new@example.com',
      role: 'operator',
      name: 'Nuevo',
      password: 'first-pass-1',
    });
    request.flush({});
    http.expectOne('api/projects/4/members').flush([ana, bea]);
  });

  it('does not send without a valid email', () => {
    open();
    type('member-email', 'nope');

    submit();

    http.expectNone('api/projects/4/members');
  });

  it('shows what the server refused when adding', () => {
    open();
    type('member-email', 'new@example.com');

    submit();
    http
      .expectOne('api/projects/4/members')
      .flush(
        { errors: { name: ['The name field is required.'] } },
        { status: 422, statusText: 'Invalid' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain(
      'The name field is required.',
    );
  });

  it('shows an error when the members cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [MembersPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(MembersPage);
    fixture.detectChanges();

    http.expectOne('api/projects/4/members').flush({}, { status: 403, statusText: 'Forbidden' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
