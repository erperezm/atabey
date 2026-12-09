import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Returnable } from './customer-returns-api';
import { SaleReturnPage } from './sale-return-page';

const returnable: Returnable = {
  sale: {
    id: 9,
    reference: 'INV-000009',
    sold_on: '2026-12-01',
    payment_type: 'credit',
    customer: { id: 3, name: 'Ana' },
    voided: false,
    owed: '436.00',
  },
  lines: [
    {
      sale_line_id: 21,
      product: { id: 1, code: 'FUN-1', name: 'Copper' },
      packaging: null,
      unit_price: '100.0000',
      total: '236.00',
      sold: '2.000',
      returned: '0.000',
      remaining: '2.000',
    },
    {
      sale_line_id: 22,
      product: { id: 2, code: 'ORG-1', name: 'Compost' },
      packaging: null,
      unit_price: '50.0000',
      total: '200.00',
      sold: '4.000',
      returned: '4.000',
      remaining: '0.000',
    },
  ],
};

describe('SaleReturnPage', () => {
  let fixture: ComponentFixture<SaleReturnPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const base = 'api/projects/4/sales/9';

  function open(data: Returnable = returnable) {
    TestBed.configureTestingModule({
      imports: [SaleReturnPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4', saleId: '9' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(SaleReturnPage);
    fixture.detectChanges();
    http.expectOne(`${base}/returnable`).flush(data);
    fixture.detectChanges();
  }

  const type = (selector: string, value: string) => {
    const input = root().querySelector<HTMLInputElement>(selector)!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
  };

  afterEach(() => http.verify());

  it('shows each line with what is left to return and what the customer owes', () => {
    open();
    expect(root().textContent).toContain('INV-000009');
    expect(root().textContent).toContain('436.00');
    const inputs = root().querySelectorAll<HTMLInputElement>('tbody input');
    expect(inputs.length).toBe(2);
    expect(inputs[0].disabled).toBe(false);
    expect(inputs[1].disabled).toBe(true);
  });

  it('sends only the lines with a quantity and goes back to the sales', () => {
    open();
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    type('tbody tr:nth-child(1) input', '1');
    type('#reason', 'Damaged');
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    const req = http.expectOne(`${base}/returns`);
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toMatchObject({
      reason: 'Damaged',
      refund_method: 'cash',
      lines: [{ sale_line_id: 21, quantity: 1 }],
    });
    req.flush({ id: 1, reference: 'RET-000001' });
    expect(navigate).toHaveBeenCalledWith(['/projects', 4, 'sales']);
  });

  it('asks for a quantity before sending anything', () => {
    open();
    type('#reason', 'Damaged');
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    fixture.detectChanges();
    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });

  it('shows what the server refuses', () => {
    open();
    type('tbody tr:nth-child(1) input', '1');
    type('#reason', 'Damaged');
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    http
      .expectOne(`${base}/returns`)
      .flush(
        { errors: { 'lines.0.quantity': ['Only 1 can still be returned.'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();
    expect(root().textContent).toContain('Only 1 can still be returned.');
  });

  it('does not offer a return for a voided sale', () => {
    open({ ...returnable, sale: { ...returnable.sale, voided: true } });
    expect(root().querySelector('form')).toBeNull();
    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });
});
