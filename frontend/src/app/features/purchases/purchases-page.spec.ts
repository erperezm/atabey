import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Purchase } from './purchases-api';
import { PurchasesPage } from './purchases-page';

const purchase = (id: number, overrides: Partial<Purchase> = {}): Purchase => ({
  id,
  number: null,
  status: 'draft',
  purchase_date: '2026-12-05',
  supplier: { id: 7, name: `Supplier ${id}` },
  supplier_invoice: `A-${id}`,
  kind: 'container',
  payment_terms: 'cash',
  due_date: null,
  origin: null,
  currency: 'DOP',
  exchange_rate: '1.000000',
  rate_overridden: false,
  line_count: 2,
  total: '3010.00',
  total_dop: '3010.00',
  expenses_total_dop: '0.00',
  proration_method: 'quantity',
  created_by: { id: 1, name: 'Ana' },
  confirmed_at: null,
  voided: null,
  corrected: null,
  editable: true,
  ...overrides,
});

describe('PurchasesPage', () => {
  let fixture: ComponentFixture<PurchasesPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));
  const page = (list: Purchase[]) => ({
    data: list,
    meta: { current_page: 1, last_page: 1, per_page: 25, total: list.length },
  });

  function open(
    allowed: string[],
    list = [
      purchase(1),
      purchase(2, {
        status: 'confirmed',
        number: 'PUR-000001',
        editable: false,
        currency: 'USD',
        total: '100.00',
        total_dop: '5850.00',
        payment_terms: 'credit',
      }),
    ],
  ) {
    TestBed.configureTestingModule({
      imports: [PurchasesPage, translocoTesting],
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
    fixture = TestBed.createComponent(PurchasesPage);
    fixture.detectChanges();
    http
      .expectOne((r) => r.url === 'api/projects/4/suppliers')
      .flush({ data: [], meta: { current_page: 1, last_page: 1, per_page: 100, total: 0 } });
    http.expectOne('api/projects/4/purchases?page=1').flush(page(list));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the purchases with their status, number, and the peso value of a dollar one', () => {
    open(['purchases.view']);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows[0].textContent).toContain('Supplier 1');
    expect(rows[0].textContent).toContain('A-1');
    expect(rows[0].textContent).toContain('Draft');
    expect(rows[0].textContent).toContain('Lines: 2');
    expect(rows[1].textContent).toContain('PUR-000001');
    expect(rows[1].textContent).toContain('USD 100.00');
    expect(rows[1].textContent).toContain('RD$ 5850.00');
    expect(rows[1].textContent).toContain('Credit');
  });

  it('offers edit only on what the person may change and view on the rest', () => {
    open(['purchases.view']);

    expect(
      root().querySelector('a[aria-label="Edit the purchase from Supplier 1"]'),
    ).not.toBeNull();
    expect(
      root().querySelector('a[aria-label="View the purchase from Supplier 2"]'),
    ).not.toBeNull();
    expect(root().querySelector('a[aria-label="Edit the purchase from Supplier 2"]')).toBeNull();
    expect(button('Delete')).toBeUndefined();
  });

  it('asks to confirm before deleting, then reloads', () => {
    open(['purchases.view', 'purchases.delete']);

    button('Delete')!.click();
    fixture.detectChanges();
    button('Confirm delete')!.click();

    http
      .expectOne({ method: 'DELETE', url: 'api/projects/4/purchases/1' })
      .flush(null, { status: 204, statusText: 'No Content' });
    http.expectOne('api/projects/4/purchases?page=1').flush(page([]));
    fixture.detectChanges();
    expect(root().textContent).toContain('No purchases yet.');
  });

  it('shows the reason when the server refuses to delete', () => {
    open(['purchases.view', 'purchases.delete']);

    button('Delete')!.click();
    fixture.detectChanges();
    button('Confirm delete')!.click();
    http
      .expectOne({ method: 'DELETE', url: 'api/projects/4/purchases/1' })
      .flush(
        { message: 'Only a draft purchase can be changed or deleted.' },
        { status: 409, statusText: 'Conflict' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('Only a draft purchase');
  });

  it('searches from the first page with what was typed', () => {
    open(['purchases.view']);
    const q = root().querySelector('#q') as HTMLInputElement;
    q.value = 'A-10';
    q.dispatchEvent(new Event('input'));
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    http.expectOne('api/projects/4/purchases?q=A-10&page=1').flush(page([]));
    fixture.detectChanges();
    expect(root().textContent).toContain('No purchases match that search.');
  });

  it('offers to delete a voided purchase only with the permission', () => {
    open(
      ['purchases.view', 'purchases.delete'],
      [purchase(5, { status: 'voided', number: 'PUR-000005', editable: false })],
    );

    button('Delete')!.click();
    fixture.detectChanges();
    button('Confirm delete')!.click();

    http
      .expectOne({ method: 'DELETE', url: 'api/projects/4/purchases/5' })
      .flush(null, { status: 204, statusText: 'No Content' });
    http.expectOne('api/projects/4/purchases?page=1').flush(page([]));
  });

  it('does not offer to delete a voided purchase without the permission', () => {
    open(['purchases.view'], [purchase(5, { status: 'voided', editable: false })]);

    expect(button('Delete')).toBeUndefined();
  });
});
