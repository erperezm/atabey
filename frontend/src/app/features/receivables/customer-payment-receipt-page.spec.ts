import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { CustomerPaymentReceiptPage } from './customer-payment-receipt-page';

describe('CustomerPaymentReceiptPage', () => {
  let fixture: ComponentFixture<CustomerPaymentReceiptPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [CustomerPaymentReceiptPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4', paymentId: '7' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(CustomerPaymentReceiptPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows what was received, from whom and which invoices it paid', () => {
    http.expectOne('api/projects/4/customer-payments/7').flush({
      id: 7,
      number: 'PAY-000007',
      customer: { id: 1, name: 'Ana Perez' },
      paid_on: '2026-12-08',
      method: 'check',
      reference: 'CH-55',
      amount: '286.00',
      note: null,
      created_by: null,
      voided: null,
      allocations: [
        { sale_id: 1, invoice: 'INV-000001', applied: '236.00' },
        { sale_id: 2, invoice: 'INV-000002', applied: '50.00' },
      ],
    });
    fixture.detectChanges();

    const text = root().textContent!;
    expect(text).toContain('PAY-000007');
    expect(text).toContain('Ana Perez');
    expect(text).toContain('CH-55');
    expect(text).toContain('INV-000002');
    expect(text).toContain('RD$ 286.00');
  });

  it('prints the page', () => {
    const print = vi.spyOn(window, 'print').mockImplementation(() => undefined);
    http.expectOne('api/projects/4/customer-payments/7').flush({
      id: 7,
      number: 'PAY-000007',
      customer: null,
      paid_on: '2026-12-08',
      method: 'cash',
      reference: null,
      amount: '10.00',
      note: null,
      created_by: null,
      voided: null,
      allocations: [],
    });
    fixture.detectChanges();

    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes('Print'))!.click();

    expect(print).toHaveBeenCalled();
  });

  it('says so when the receipt cannot be loaded', () => {
    http
      .expectOne('api/projects/4/customer-payments/7')
      .flush({}, { status: 404, statusText: 'Not Found' });
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });
});
