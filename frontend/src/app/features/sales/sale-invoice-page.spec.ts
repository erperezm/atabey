import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { SaleInvoicePage } from './sale-invoice-page';
import { SaleDetail } from './sales-api';

const sale: SaleDetail = {
  id: 5,
  number: 5,
  reference: 'INV-000005',
  total: '236.00',
  sold_on: '2026-12-08',
  payment_type: 'credit',
  due_date: '2027-01-07',
  customer: { id: 2, name: 'Colmado Rosa' },
  customer_document: '101010101',
  seller: { id: 1, name: 'Ana' },
  issuer: { name: 'Cibao', tax_id: '131234569', address: 'Calle 1, Santiago' },
  voided: null,
  subtotal: '200.00',
  discount_total: '0.00',
  itbis_total: '36.00',
  lines: [
    {
      id: 1,
      product: { id: 1, code: 'P-1', name: 'Fungicide' },
      packaging: null,
      quantity: '2.000',
      unit_price: '100.0000',
      discount_percent: '0.00',
      itbis_rate: '18.00',
      discount_amount: '0.00',
      net_amount: '200.00',
      itbis_amount: '36.00',
      total: '236.00',
    },
  ],
};

describe('SaleInvoicePage', () => {
  let fixture: ComponentFixture<SaleInvoicePage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  function open(query: Record<string, string> = {}) {
    TestBed.configureTestingModule({
      imports: [SaleInvoicePage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: {
              paramMap: convertToParamMap({ id: '4', saleId: '5' }),
              queryParamMap: convertToParamMap(query),
            },
          },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SaleInvoicePage);
    fixture.detectChanges();
  }

  afterEach(() => {
    // The sending log under the invoice has its own spec; here it only has to ask for its list.
    http.match('api/projects/4/sales/5/deliveries').forEach((req) => req.flush([]));
    http.verify();
  });

  it('shows the issuer, customer, lines and totals', () => {
    open();
    http.expectOne('api/projects/4/sales/5').flush(sale);
    fixture.detectChanges();

    const text = root().textContent!;
    for (const expected of [
      'Cibao',
      '131234569',
      'Calle 1, Santiago',
      'INV-000005',
      'Colmado Rosa',
      '101010101',
      'Fungicide',
      '236.00',
      '36.00',
    ]) {
      expect(text).toContain(expected);
    }
  });

  it('starts as an 80 mm ticket and switches to the letter page', () => {
    open();
    http.expectOne('api/projects/4/sales/5').flush(sale);
    fixture.detectChanges();
    expect(root().querySelector('.invoice')!.classList).toContain('ticket');
    expect(document.head.textContent).toContain('80mm');

    [...root().querySelectorAll<HTMLButtonElement>('.formats button')]
      .find((b) => b.textContent!.includes('Letter'))!
      .click();
    fixture.detectChanges();

    expect(root().querySelector('.invoice')!.classList).toContain('letter');
    expect(document.head.textContent).toContain('size: letter');
  });

  it('opens as a letter page when asked to', () => {
    open({ format: 'letter' });
    http.expectOne('api/projects/4/sales/5').flush(sale);
    fixture.detectChanges();

    expect(root().querySelector('.invoice')!.classList).toContain('letter');
  });

  it('links to the PDF the server makes for the customer', () => {
    open();
    http.expectOne('api/projects/4/sales/5').flush(sale);
    fixture.detectChanges();

    const link = root().querySelector('a[href$="/projects/4/sales/5/pdf"]');
    expect(link?.textContent).toContain('Download the PDF');
  });

  it('says so when the invoice cannot be loaded', () => {
    open();
    http.expectOne('api/projects/4/sales/5').flush({}, { status: 404, statusText: 'Not Found' });
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });
});
