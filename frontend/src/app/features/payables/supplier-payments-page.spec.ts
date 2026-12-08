import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { SupplierPayment } from './supplier-payments-api';
import { SupplierPaymentsPage } from './supplier-payments-page';

const payment = (id: number, overrides: Partial<SupplierPayment> = {}): SupplierPayment => ({
  id,
  number: `SPY-00000${id}`,
  supplier: { id: 1, name: 'Agro Import SRL' },
  paid_on: '2026-12-08',
  method: 'transfer',
  reference: 'TRF-889',
  currency: 'DOP',
  exchange_rate: '1.000000',
  amount: '3000.00',
  amount_dop: '3000.00',
  note: null,
  created_by: null,
  voided: null,
  allocations: [
    {
      payable_id: 1,
      document: 'PUR-000001',
      currency: 'DOP',
      applied: '3000.00',
      paid: '3000.00',
      exchange_difference: '0.00',
    },
  ],
  ...overrides,
});

describe('SupplierPaymentsPage', () => {
  let fixture: ComponentFixture<SupplierPaymentsPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));
  const page = (list: SupplierPayment[]) => ({
    data: list,
    meta: { current_page: 1, last_page: 1, per_page: 25, total: list.length },
  });

  function open(
    allowed: string[],
    list = [payment(1), payment(2, { voided: { at: null, by: 'Ana', reason: 'Wrong account' } })],
  ) {
    TestBed.configureTestingModule({
      imports: [SupplierPaymentsPage, translocoTesting],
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
    fixture = TestBed.createComponent(SupplierPaymentsPage);
    fixture.detectChanges();
    http
      .expectOne((r) => r.url === 'api/projects/4/suppliers')
      .flush({ data: [], meta: { current_page: 1, last_page: 1, per_page: 100, total: 0 } });
    http.expectOne('api/projects/4/supplier-payments?page=1').flush(page(list));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the payments with what each paid and the exchange difference', () => {
    open(
      ['supplier_payments.view'],
      [
        payment(1, {
          currency: 'DOP',
          allocations: [
            {
              payable_id: 1,
              document: 'PUR-000001',
              currency: 'USD',
              applied: '100.00',
              paid: '6000.00',
              exchange_difference: '200.00',
            },
          ],
        }),
      ],
    );

    const text = root().querySelector('tbody tr')!.textContent!;
    expect(text).toContain('SPY-000001');
    expect(text).toContain('PUR-000001: USD 100.00');
    expect(text).toContain('RD$ 200.00');
  });

  it('shows why a payment was voided', () => {
    open(['supplier_payments.view']);

    expect(root().querySelectorAll('tbody tr')[1].textContent).toContain('Wrong account');
  });

  it('voids a payment with a reason when allowed', () => {
    open(['supplier_payments.view', 'supplier_payments.void'], [payment(1)]);

    button('Void')!.click();
    fixture.detectChanges();
    const input = root().querySelector<HTMLInputElement>('.void-panel input')!;
    input.value = 'Wrong account';
    input.dispatchEvent(new Event('input'));
    button('Confirm void')!.click();

    const req = http.expectOne('api/projects/4/supplier-payments/1/void');
    expect(req.request.body).toEqual({ reason: 'Wrong account' });
    req.flush(payment(1));
    http.expectOne('api/projects/4/supplier-payments?page=1').flush(page([payment(1)]));
  });

  it('deletes a voided payment only for who may', () => {
    open(['supplier_payments.view']);
    expect(button('Delete')).toBeUndefined();
  });
});
