import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';

import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Payable } from './payables-api';
import { SupplierPaymentFormPage } from './supplier-payment-form-page';

const debt = (id: number, overrides: Partial<Payable> = {}): Payable => ({
  id,
  source: { type: 'purchase', id, number: `PUR-00000${id}`, supplier_invoice: null },
  supplier: { id: 1, name: 'Agro Import SRL' },
  issued_on: '2026-12-05',
  due_date: '2027-01-04',
  currency: 'DOP',
  amount: '3000.00',
  amount_paid: '0.00',
  balance: '3000.00',
  status: 'open',
  overdue: false,
  days_overdue: 0,
  ...overrides,
});

describe('SupplierPaymentFormPage', () => {
  let fixture: ComponentFixture<SupplierPaymentFormPage>;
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
      imports: [SupplierPaymentFormPage, translocoTesting],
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
    fixture = TestBed.createComponent(SupplierPaymentFormPage);
    fixture.detectChanges();
    http
      .expectOne((r) => r.url === 'api/projects/4/suppliers')
      .flush({
        data: [{ id: 1, name: 'Agro Import SRL' }],
        meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 },
      });
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  /** Chooses the supplier and shows its two open debts. */
  function chooseSupplier() {
    const select = root().querySelector<HTMLSelectElement>('#supplier')!;
    select.selectedIndex = 1;
    select.dispatchEvent(new Event('change'));
    http.expectOne('api/projects/4/payables?supplier_id=1&status=open&per_page=100').flush({
      data: [debt(1), debt(2, { balance: '500.00', amount: '500.00' })],
      meta: { current_page: 1, last_page: 1, per_page: 100, total: 2 },
    });
    fixture.detectChanges();
  }

  it('shows the open debts of the chosen supplier', () => {
    chooseSupplier();

    const rows = root().querySelectorAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].textContent).toContain('PUR-000001');
    expect(rows[0].textContent).toContain('DOP 3000.00');
  });

  it('pays one debt in full and part of another, sending the amounts typed', () => {
    chooseSupplier();
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    button('Pay in full')!.click();
    type('#pay-2', '200');
    fixture.detectChanges();
    expect(root().textContent).toContain('DOP 3200.00');
    button('Record payment')!.click();

    const req = http.expectOne('api/projects/4/supplier-payments');
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toMatchObject({
      supplier_id: 1,
      method: 'transfer',
      currency: 'DOP',
      allocations: [
        { payable_id: 1, amount: '3000.00' },
        { payable_id: 2, amount: '200' },
      ],
    });
    req.flush({ id: 7, number: 'SPY-000001' }, { status: 201, statusText: 'Created' });
    expect(navigate).toHaveBeenCalledWith(['/projects', 4, 'supplier-payments']);
  });

  it('asks for an amount before sending anything', () => {
    chooseSupplier();

    button('Record payment')!.click();
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')?.textContent).toContain('type an amount');
  });

  it("shows the server's reason when an amount is above the balance", () => {
    chooseSupplier();

    type('#pay-1', '3500');
    button('Record payment')!.click();
    http.expectOne('api/projects/4/supplier-payments').flush(
      {
        message: 'invalid',
        errors: { 'allocations.0.amount': ['This is more than what is owed (3000.00).'] },
      },
      { status: 422, statusText: 'Unprocessable' },
    );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')?.textContent).toContain('more than what is owed');
  });
});
