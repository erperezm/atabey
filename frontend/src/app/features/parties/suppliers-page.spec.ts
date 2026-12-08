import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Supplier } from './suppliers-api';
import { SuppliersPage } from './suppliers-page';

const supplier = (id: number, name: string, active = true): Supplier => ({
  id,
  document_type: 'rnc',
  document_number: '131234569',
  name,
  contact_name: 'Rosa',
  phone: null,
  email: null,
  currency: 'DOP',
  credit_days: 30,
  lead_time_days: null,
  active,
});

describe('SuppliersPage', () => {
  let fixture: ComponentFixture<SuppliersPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));
  const listUrl = (query = 'page=1') => `api/projects/4/suppliers?${query}`;
  const page = (list: Supplier[], current = 1, last = 1) => ({
    data: list,
    meta: { current_page: current, last_page: last, per_page: 25, total: list.length },
  });

  function open(allowed: string[], list = [supplier(1, 'Agro Sur'), supplier(2, 'Viejo', false)]) {
    TestBed.configureTestingModule({
      imports: [SuppliersPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
        { provide: ProjectPermissions, useValue: { can: (p: string) => allowed.includes(p) } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SuppliersPage);
    fixture.detectChanges();
    http.expectOne(listUrl()).flush(page(list));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists suppliers with their tax id written with dashes and their status', () => {
    open(['suppliers.view']);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].textContent).toContain('Agro Sur');
    expect(rows[0].textContent).toContain('1-31-23456-9');
    expect(rows[0].textContent).toContain('30');
    expect(rows[1].textContent).toContain('Inactive');
  });

  it('writes a cédula as 3-7-1 digits', () => {
    open(
      ['suppliers.view'],
      [{ ...supplier(1, 'Juan'), document_type: 'cedula', document_number: '00100000009' }],
    );

    expect(root().textContent).toContain('001-0000000-9');
  });

  it('shows the buttons only to who may use them', () => {
    open(['suppliers.view']);
    expect(root().textContent).not.toContain('Add supplier');
    expect(button('Delete')).toBeUndefined();
  });

  it('offers add, edit and delete to who may', () => {
    open(['suppliers.view', 'suppliers.create', 'suppliers.update', 'suppliers.delete']);
    expect(root().textContent).toContain('Add supplier');
    expect(root().querySelectorAll('a[aria-label^="Edit"]').length).toBe(2);
    expect(root().querySelectorAll('button[aria-label^="Delete"]').length).toBe(2);
  });

  it('searches from the first page with what was typed', () => {
    open(['suppliers.view']);
    const input = root().querySelector('#q') as HTMLInputElement;
    input.value = 'agro';
    input.dispatchEvent(new Event('input'));
    button('Search')!.click();

    http.expectOne(listUrl('q=agro&page=1')).flush(page([supplier(1, 'Agro Sur')]));
    fixture.detectChanges();
    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('tells apart an empty project from a search without results', () => {
    open(['suppliers.view'], []);
    expect(root().textContent).toContain('There are no suppliers yet.');

    const input = root().querySelector('#q') as HTMLInputElement;
    input.value = 'zzz';
    input.dispatchEvent(new Event('input'));
    button('Search')!.click();
    http.expectOne(listUrl('q=zzz&page=1')).flush(page([]));
    fixture.detectChanges();
    expect(root().textContent).toContain('No supplier matches the search.');
  });

  it('asks to confirm before deleting, then reloads', () => {
    open(['suppliers.view', 'suppliers.delete']);
    (root().querySelector('button[aria-label="Delete Agro Sur"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    button('Confirm delete')!.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/suppliers/1' }).flush(null, {
      status: 204,
      statusText: 'No Content',
    });
    http.expectOne(listUrl()).flush(page([supplier(2, 'Viejo', false)]));
    fixture.detectChanges();
    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('shows why a supplier cannot be deleted when the server refuses', () => {
    open(['suppliers.view', 'suppliers.delete']);
    (root().querySelector('button[aria-label="Delete Agro Sur"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    button('Confirm delete')!.click();

    http
      .expectOne({ method: 'DELETE', url: 'api/projects/4/suppliers/1' })
      .flush({ message: 'This supplier has expenses.' }, { status: 409, statusText: 'Conflict' });
    fixture.detectChanges();
    expect(root().querySelector('[role="alert"]')?.textContent).toContain('has expenses');
  });

  it('says so when the list cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [SuppliersPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
        { provide: ProjectPermissions, useValue: { can: () => true } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SuppliersPage);
    fixture.detectChanges();
    http.expectOne(listUrl()).flush(null, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('could not be loaded');
  });
});
