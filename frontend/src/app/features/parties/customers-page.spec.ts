import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Customer } from './customers-api';
import { CustomersPage } from './customers-page';

const customer = (id: number, name: string, active = true): Customer => ({
  id,
  document_type: 'rnc',
  document_number: '131234569',
  name,
  email: null,
  phone: '+18095550101',
  whatsapp: null,
  telegram: null,
  preferred_channels: [],
  credit_days: 30,
  credit_limit: null,
  suspend_after_days: 30,
  credit_suspended: false,
  active,
  is_internal: false,
});

describe('CustomersPage', () => {
  let fixture: ComponentFixture<CustomersPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));
  const listUrl = (query = 'page=1') => `api/projects/4/customers?${query}`;
  const page = (list: Customer[], current = 1, last = 1) => ({
    data: list,
    meta: { current_page: current, last_page: last, per_page: 25, total: list.length },
  });

  function open(
    allowed: string[],
    list = [customer(1, 'Colmado Sol'), customer(2, 'Viejo', false)],
  ) {
    TestBed.configureTestingModule({
      imports: [CustomersPage, translocoTesting],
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
    fixture = TestBed.createComponent(CustomersPage);
    fixture.detectChanges();
    http.expectOne(listUrl()).flush(page(list));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists customers with their tax id written with dashes and their status', () => {
    open(['customers.view']);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].textContent).toContain('Colmado Sol');
    expect(rows[0].textContent).toContain('1-31-23456-9');
    expect(rows[0].textContent).toContain('30');
    expect(rows[1].textContent).toContain('Inactive');
  });

  it('writes a cédula as 3-7-1 digits', () => {
    open(
      ['customers.view'],
      [{ ...customer(1, 'Juan'), document_type: 'cedula', document_number: '00100000009' }],
    );

    expect(root().textContent).toContain('001-0000000-9');
  });

  it('shows the phone as contact and a dash when the customer has no tax id', () => {
    open(
      ['customers.view'],
      [{ ...customer(1, 'Mostrador'), document_type: null, document_number: null }],
    );

    const row = root().querySelector('tbody tr')!;
    expect(row.textContent).toContain('+18095550101');
    expect(row.textContent).not.toContain('RNC');
    expect(row.textContent).toContain('—');
  });

  it('marks the internal-use customer and never offers to delete it', () => {
    open(
      ['customers.view', 'customers.update', 'customers.delete'],
      [{ ...customer(1, 'Uso interno'), is_internal: true }, customer(2, 'Colmado Sol')],
    );

    const rows = root().querySelectorAll('tbody tr');
    expect(rows[0].textContent).toContain('Internal use');
    expect(rows[0].querySelector('a[aria-label^="Edit"]')).not.toBeNull();
    expect(rows[0].querySelector('button')).toBeNull();
    expect(rows[1].querySelector('button[aria-label^="Delete"]')).not.toBeNull();
  });

  it('shows the buttons only to who may use them', () => {
    open(['customers.view']);
    expect(root().textContent).not.toContain('Add customer');
    expect(button('Delete')).toBeUndefined();
  });

  it('offers add, edit and delete to who may', () => {
    open(['customers.view', 'customers.create', 'customers.update', 'customers.delete']);
    expect(root().textContent).toContain('Add customer');
    expect(root().querySelectorAll('a[aria-label^="Edit"]').length).toBe(2);
    expect(root().querySelectorAll('button[aria-label^="Delete"]').length).toBe(2);
  });

  it('searches from the first page with what was typed', () => {
    open(['customers.view']);
    const input = root().querySelector('#q') as HTMLInputElement;
    input.value = 'agro';
    input.dispatchEvent(new Event('input'));
    button('Search')!.click();

    http.expectOne(listUrl('q=agro&page=1')).flush(page([customer(1, 'Colmado Sol')]));
    fixture.detectChanges();
    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('tells apart an empty project from a search without results', () => {
    open(['customers.view'], []);
    expect(root().textContent).toContain('There are no customers yet.');

    const input = root().querySelector('#q') as HTMLInputElement;
    input.value = 'zzz';
    input.dispatchEvent(new Event('input'));
    button('Search')!.click();
    http.expectOne(listUrl('q=zzz&page=1')).flush(page([]));
    fixture.detectChanges();
    expect(root().textContent).toContain('No customer matches the search.');
  });

  it('asks to confirm before deleting, then reloads', () => {
    open(['customers.view', 'customers.delete']);
    (root().querySelector('button[aria-label="Delete Colmado Sol"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    button('Confirm delete')!.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/customers/1' }).flush(null, {
      status: 204,
      statusText: 'No Content',
    });
    http.expectOne(listUrl()).flush(page([customer(2, 'Viejo', false)]));
    fixture.detectChanges();
    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('says so when the list cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [CustomersPage, translocoTesting],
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
    fixture = TestBed.createComponent(CustomersPage);
    fixture.detectChanges();
    http.expectOne(listUrl()).flush(null, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('could not be loaded');
  });
});
