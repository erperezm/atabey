import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { SaleRow } from './sales-api';
import { SalesPage } from './sales-page';

const sale = (id: number, overrides: Partial<SaleRow> = {}): SaleRow => ({
  id,
  reference: `INV-00000${id}`,
  sold_on: '2026-12-08',
  payment_type: 'cash',
  customer: { id: 1, name: 'Colmado Rosa' },
  seller: { id: 1, name: 'Ana' },
  total: '236.00',
  voided: null,
  ...overrides,
});

describe('SalesPage', () => {
  let fixture: ComponentFixture<SalesPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));
  const page = (list: SaleRow[]) => ({
    data: list,
    meta: { current_page: 1, last_page: 1, per_page: 25, total: list.length },
  });

  function open(
    allowed: string[],
    list = [sale(1), sale(2, { voided: { at: null, by: 'Ana', reason: 'Wrong customer' } })],
  ) {
    TestBed.configureTestingModule({
      imports: [SalesPage, translocoTesting],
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
    fixture = TestBed.createComponent(SalesPage);
    fixture.detectChanges();
    http
      .expectOne((r) => r.url === 'api/projects/4/customers')
      .flush({ data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } });
    http.expectOne('api/projects/4/sales?page=1').flush(page(list));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the invoices with their customer and total', () => {
    open(['sales.view'], [sale(1)]);

    const text = root().querySelector('tbody tr')!.textContent!;
    expect(text).toContain('INV-000001');
    expect(text).toContain('Colmado Rosa');
    expect(text).toContain('RD$ 236.00');
  });

  it('shows why an invoice was voided', () => {
    open(['sales.view']);

    expect(root().querySelectorAll('tbody tr')[1].textContent).toContain('Wrong customer');
  });

  it('voids an invoice with a reason when allowed', () => {
    open(['sales.view', 'sales.void'], [sale(1)]);

    button('Void')!.click();
    fixture.detectChanges();
    const input = root().querySelector<HTMLInputElement>('.void-panel input')!;
    input.value = 'Wrong customer';
    input.dispatchEvent(new Event('input'));
    button('Confirm void')!.click();

    const req = http.expectOne('api/projects/4/sales/1/void');
    expect(req.request.body).toEqual({ reason: 'Wrong customer' });
    req.flush({});
    http.expectOne('api/projects/4/sales?page=1').flush(page([sale(1)]));
  });

  it('shows the reason the server gives when it refuses', () => {
    open(['sales.view', 'sales.void'], [sale(1)]);

    button('Void')!.click();
    fixture.detectChanges();
    const input = root().querySelector<HTMLInputElement>('.void-panel input')!;
    input.value = 'Wrong customer';
    input.dispatchEvent(new Event('input'));
    button('Confirm void')!.click();
    http
      .expectOne('api/projects/4/sales/1/void')
      .flush({ message: 'It has collections.' }, { status: 409, statusText: 'Conflict' });
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')!.textContent).toContain('It has collections.');
  });

  it('deletes a voided invoice only for who may', () => {
    open(['sales.view']);
    expect(button('Delete')).toBeUndefined();
  });

  it('filters by dates', () => {
    open(['sales.view'], [sale(1)]);

    const from = root().querySelector<HTMLInputElement>('#from')!;
    from.value = '2026-12-01';
    from.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    http.expectOne('api/projects/4/sales?from=2026-12-01&page=1').flush(page([sale(1)]));
  });
});
