import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { CustomerPaymentFormPage } from './customer-payment-form-page';
import { Receivable } from './receivables-api';

const invoice = (id: number, balance: string): Receivable => ({
  id,
  invoice: `INV-00000${id}`,
  customer: { id: 1, name: 'Ana Perez' },
  issued_on: '2026-12-05',
  due_date: '2027-01-04',
  total: balance,
  amount_paid: '0.00',
  balance,
  status: 'open',
  overdue: false,
  days_overdue: 0,
});

describe('CustomerPaymentFormPage', () => {
  let fixture: ComponentFixture<CustomerPaymentFormPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const type = (selector: string, value: string) => {
    const input = root().querySelector<HTMLInputElement>(selector)!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
  };
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [CustomerPaymentFormPage, translocoTesting],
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
    fixture = TestBed.createComponent(CustomerPaymentFormPage);
    fixture.detectChanges();
    http
      .expectOne((r) => r.url === 'api/projects/4/customers')
      .flush({
        data: [{ id: 1, name: 'Ana Perez' }],
        meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
      });
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  /** Chooses the customer and shows its two open invoices. */
  function chooseCustomer() {
    const select = root().querySelector<HTMLSelectElement>('#customer')!;
    select.selectedIndex = 1;
    select.dispatchEvent(new Event('change'));
    http.expectOne('api/projects/4/receivables?customer_id=1&status=open&per_page=100').flush({
      data: [invoice(1, '236.00'), invoice(2, '118.00')],
      meta: { current_page: 1, last_page: 1, per_page: 100, total: 2 },
    });
    fixture.detectChanges();
  }

  it('shows the open invoices of the chosen customer', () => {
    chooseCustomer();

    const rows = root().querySelectorAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].textContent).toContain('INV-000001');
    expect(rows[0].textContent).toContain('RD$ 236.00');
  });

  it('pays one invoice in full and part of another, then opens the receipt', () => {
    chooseCustomer();
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    button('Pay in full')!.click();
    type('#pay-2', '50');
    fixture.detectChanges();
    expect(root().textContent).toContain('RD$ 286.00');
    button('Record collection')!.click();

    const req = http.expectOne('api/projects/4/customer-payments');
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toMatchObject({
      customer_id: 1,
      method: 'cash',
      allocations: [
        { sale_id: 1, amount: '236.00' },
        { sale_id: 2, amount: '50' },
      ],
    });
    req.flush({ id: 7, number: 'PAY-000001' }, { status: 201, statusText: 'Created' });
    expect(navigate).toHaveBeenCalledWith(['/projects', 4, 'customer-payments', 7, 'receipt']);
  });

  it('asks for an amount before sending anything', () => {
    chooseCustomer();

    button('Record collection')!.click();
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')?.textContent).toContain('type an amount');
  });

  it("shows the server's reason when an amount is above the balance", () => {
    chooseCustomer();

    type('#pay-1', '500');
    button('Record collection')!.click();
    http.expectOne('api/projects/4/customer-payments').flush(
      {
        message: 'invalid',
        errors: {
          'allocations.0.amount': ['This is more than what is owed on the invoice (236.00).'],
        },
      },
      { status: 422, statusText: 'Unprocessable' },
    );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')?.textContent).toContain('more than what is owed');
  });
});
