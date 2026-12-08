import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { CustomerPayment } from './customer-payments-api';
import { CustomerPaymentsPage } from './customer-payments-page';

const payment = (id: number, overrides: Partial<CustomerPayment> = {}): CustomerPayment => ({
  id,
  number: `PAY-00000${id}`,
  customer: { id: 1, name: 'Ana Perez' },
  paid_on: '2026-12-08',
  method: 'transfer',
  reference: 'TRF-1',
  amount: '236.00',
  note: null,
  created_by: null,
  voided: null,
  allocations: [{ sale_id: 1, invoice: 'INV-000001', applied: '236.00' }],
  ...overrides,
});

describe('CustomerPaymentsPage', () => {
  let fixture: ComponentFixture<CustomerPaymentsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));
  const page = (list: CustomerPayment[]) => ({
    data: list,
    meta: { current_page: 1, last_page: 1, per_page: 25, total: list.length },
  });

  function open(
    allowed: string[],
    list = [payment(1), payment(2, { voided: { at: null, by: 'Ana', reason: 'Bounced check' } })],
  ) {
    TestBed.configureTestingModule({
      imports: [CustomerPaymentsPage, translocoTesting],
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
    fixture = TestBed.createComponent(CustomerPaymentsPage);
    fixture.detectChanges();
    http
      .expectOne((r) => r.url === 'api/projects/4/customers')
      .flush({ data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } });
    http.expectOne('api/projects/4/customer-payments?page=1').flush(page(list));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the collections with the invoices each paid', () => {
    open(['customer_payments.view'], [payment(1)]);

    const text = root().querySelector('tbody tr')!.textContent!;
    expect(text).toContain('PAY-000001');
    expect(text).toContain('INV-000001: RD$ 236.00');
    expect(text).toContain('Ana Perez');
  });

  it('shows why a collection was voided', () => {
    open(['customer_payments.view']);

    expect(root().querySelectorAll('tbody tr')[1].textContent).toContain('Bounced check');
  });

  it('voids a collection with a reason when allowed', () => {
    open(['customer_payments.view', 'customer_payments.void'], [payment(1)]);

    button('Void')!.click();
    fixture.detectChanges();
    const input = root().querySelector<HTMLInputElement>('.void-panel input')!;
    input.value = 'Bounced check';
    input.dispatchEvent(new Event('input'));
    button('Confirm void')!.click();

    const req = http.expectOne('api/projects/4/customer-payments/1/void');
    expect(req.request.body).toEqual({ reason: 'Bounced check' });
    req.flush(payment(1));
    http.expectOne('api/projects/4/customer-payments?page=1').flush(page([payment(1)]));
  });

  it('deletes a voided collection only for who may', () => {
    open(['customer_payments.view']);
    expect(button('Delete')).toBeUndefined();
  });
});
