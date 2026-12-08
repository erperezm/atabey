import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Product } from '../catalog/products-api';
import { PurchaseFormPage } from './purchase-form-page';
import { Purchase } from './purchases-api';

const suppliers = {
  data: [{ id: 7, name: 'Agro Import SRL' }],
  meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 },
};
const unit = { id: 1, name: 'Bottle', symbol: 'btl' };
const fungicide = {
  id: 5,
  code: 'FUN-001',
  name: 'Copper fungicide',
  unit,
  tracks_expiry: true,
  active: true,
  packagings: [{ id: 3, name: 'Box of 10', factor: '10.000', sale_price: null }],
} as unknown as Product;
const soap = {
  id: 6,
  code: 'SOA-001',
  name: 'Soap',
  unit,
  tracks_expiry: false,
  active: true,
} as unknown as Product;
const products = {
  data: [fungicide, soap],
  meta: { current_page: 1, last_page: 1, per_page: 100, total: 2 },
};
const warehouses = [
  {
    id: 1,
    name: 'Main warehouse',
    description: null,
    is_default: true,
    active: true,
    is_mine: false,
  },
  { id: 2, name: 'Annex', description: null, is_default: false, active: true, is_mine: true },
];
const locations = [
  { id: 10, warehouse_id: 1, name: 'General', description: null, is_default: true, active: true },
  { id: 20, warehouse_id: 2, name: 'General', description: null, is_default: true, active: true },
  { id: 21, warehouse_id: 2, name: 'Aisle 1', description: null, is_default: false, active: true },
];

const categories = [
  { id: 1, name: 'Freight' },
  { id: 2, name: 'Customs' },
];

const existing: Purchase = {
  id: 9,
  number: null,
  status: 'draft',
  purchase_date: '2026-12-05',
  supplier: { id: 7, name: 'Agro Import SRL' },
  supplier_invoice: 'A-1001',
  kind: 'container',
  payment_terms: 'credit',
  due_date: '2027-01-04',
  origin: 'Miami',
  currency: 'USD',
  exchange_rate: '58.500000',
  rate_overridden: false,
  proration_method: 'quantity',
  line_count: 1,
  total: '3010.00',
  total_dop: '176085.00',
  expenses_total_dop: '12500.00',
  created_by: { id: 1, name: 'Ana' },
  confirmed_at: null,
  voided: null,
  corrected: null,
  editable: true,
  lines: [
    {
      id: 31,
      product: { id: 5, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' },
      packaging: { id: 3, name: 'Box of 10', factor: '10.000' },
      quantity: '20.000',
      expected_quantity: '20.000',
      unit_cost: '150.5000',
      line_total: '3010.00',
      line_total_dop: '176085.00',
      batch_number: 'L-1',
      expiry_date: '2027-12-01',
      location: { id: 21, name: 'Aisle 1' },
      warehouse: { id: 2, name: 'Annex' },
      proration_percent: null,
      base_quantity: '200.000',
      share: '100.00',
      allocated_dop: '12500.00',
      original_unit_cost_dop: '881.2500',
      final_unit_cost_dop: '943.7500',
      suggested_price: null,
      expected_margin: null,
      batch_id: null,
    },
  ],
  expenses: [
    {
      id: 41,
      category: { id: 1, name: 'Freight' },
      description: 'Sea freight',
      supplier: null,
      currency: 'DOP',
      exchange_rate: '1.000000',
      amount: '12500.00',
      amount_dop: '12500.00',
    },
  ],
};

describe('PurchaseFormPage', () => {
  let fixture: ComponentFixture<PurchaseFormPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;
  const type = (id: string, value: string) => {
    field(id).value = value;
    field(id).dispatchEvent(new Event('input'));
  };
  const choose = (id: string, text: string) => {
    const select = field(id) as unknown as HTMLSelectElement;
    select.value = [...select.options].find((o) => o.text.includes(text))!.value;
    select.dispatchEvent(new Event('change'));
  };
  const submit = () =>
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));
  const list = (r: { url: string }, url: string) => r.url === url;

  function open(purchase?: Purchase, allowed: string[] = []) {
    TestBed.configureTestingModule({
      imports: [PurchaseFormPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        { provide: ProjectPermissions, useValue: { can: (p: string) => allowed.includes(p) } },
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: {
              paramMap: convertToParamMap(purchase ? { id: '4', purchaseId: '9' } : { id: '4' }),
            },
          },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(PurchaseFormPage);
    fixture.detectChanges();
    http.expectOne((r) => list(r, 'api/projects/4/suppliers')).flush(suppliers);
    http.expectOne((r) => list(r, 'api/projects/4/products')).flush(products);
    http.expectOne('api/projects/4/locations').flush(locations);
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
    http.expectOne('api/projects/4/expense-categories').flush(categories);
    if (purchase) {
      http.expectOne('api/projects/4/purchases/9').flush(purchase);
      http.expectOne('api/projects/4/products/5').flush(fungicide);
    }
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('starts with one line that goes to the general location of the warehouse the member works in', () => {
    open();

    expect(root().querySelectorAll('.line').length).toBe(1);
    const location = field('location-0') as unknown as HTMLSelectElement;
    expect(location.options[location.selectedIndex].text).toBe('Annex / General');
    // The same name in two warehouses is told apart by the warehouse.
    expect([...location.options].map((o) => o.text)).toContain('Main warehouse / General');
  });

  it('offers the packagings of the chosen product and asks for the expiry date only when it tracks it', () => {
    open();
    choose('product-0', 'FUN-001');
    http.expectOne('api/projects/4/products/5').flush(fungicide);
    fixture.detectChanges();

    expect(field('packaging-0').textContent).toContain('Box of 10 (×10.000)');
    expect(root().querySelector('label[for="expiry-0"]')?.textContent).toContain('required');

    choose('product-0', 'SOA-001');
    http.expectOne('api/projects/4/products/6').flush(soap);
    fixture.detectChanges();
    expect(root().querySelector('label[for="expiry-0"]')?.textContent).not.toContain('required');
  });

  it('adds and removes lines and keeps a running total', () => {
    open();
    type('quantity-0', '20');
    type('cost-0', '150.5');
    fixture.detectChanges();
    expect(root().textContent).toContain('Line total: DOP 3010.00');

    (root().querySelector('.line + p button, fieldset > p button') as HTMLButtonElement).click();
    fixture.detectChanges();
    expect(root().querySelectorAll('.line').length).toBe(2);

    (root().querySelector('button[aria-label="Remove line 2"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    expect(root().querySelectorAll('.line').length).toBe(1);
    expect(root().querySelector('.total')?.textContent).toContain('DOP 3010.00');
  });

  it('sends the header and the lines', () => {
    open();
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    type('date', '2026-12-05');
    choose('supplier', 'Agro Import');
    type('invoice', ' A-1001 ');
    type('origin', 'Miami');
    choose('product-0', 'FUN-001');
    http.expectOne('api/projects/4/products/5').flush(fungicide);
    fixture.detectChanges();
    choose('packaging-0', 'Box of 10');
    type('quantity-0', '20');
    type('cost-0', '150.5');
    type('batch-0', 'L-1');
    type('expiry-0', '2027-12-01');
    submit();

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/purchases' });
    expect(request.request.body).toEqual({
      purchase_date: '2026-12-05',
      supplier_id: 7,
      supplier_invoice: 'A-1001',
      kind: 'batch',
      payment_terms: 'cash',
      origin: 'Miami',
      currency: 'DOP',
      lines: [
        {
          product_id: 5,
          packaging_id: 3,
          quantity: 20,
          expected_quantity: null,
          unit_cost: 150.5,
          batch_number: 'L-1',
          expiry_date: '2027-12-01',
          location_id: 20,
        },
      ],
      proration_method: null,
      expenses: [],
    });
    request.flush({ ...existing, id: 10 });
    expect(navigate).toHaveBeenCalledWith(['/projects', 4, 'purchases']);
  });

  it('adds an expense in its own currency and sends it with the purchase', () => {
    open();
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    type('date', '2026-12-05');
    choose('supplier', 'Agro Import');
    choose('product-0', 'SOA-001');
    http.expectOne('api/projects/4/products/6').flush(soap);
    type('quantity-0', '2');
    type('cost-0', '10');
    const add = [...root().querySelectorAll('button')].find((b) =>
      b.textContent?.includes('Add expense'),
    );
    add!.click();
    fixture.detectChanges();
    choose('etype-0', 'Freight');
    type('edescription-0', ' Sea freight ');
    type('eamount-0', '12500');
    choose('ecurrency-0', 'RD$');
    submit();

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/purchases' });
    expect(request.request.body.expenses).toEqual([
      {
        expense_category_id: 1,
        description: 'Sea freight',
        supplier_id: null,
        currency: 'DOP',
        amount: 12500,
      },
    ]);
    request.flush(existing);
    expect(navigate).toHaveBeenCalled();
  });

  it('shows what a line costs once the expenses are shared, and asks for percentages when manual', () => {
    open(existing);
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    expect(root().textContent).toContain('RD$ 881.2500 → RD$ 943.7500');
    expect(root().textContent).toContain('100.00%');
    expect(field('percent-0')).toBeNull();

    choose('method', 'Manual percentages');
    fixture.detectChanges();
    type('percent-0', '100');
    fixture.detectChanges();
    expect(root().textContent).toContain('Percentages add up to: 100%');
    submit();

    const request = http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' });
    expect(request.request.body.proration_method).toBe('manual');
    expect(request.request.body.lines[0].proration_percent).toBe(100);
    request.flush(existing);
  });

  it('confirms a saved draft and goes back to the list', () => {
    open(existing);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    const button = [...root().querySelectorAll('button')].find((b) =>
      b.textContent?.includes('Confirm purchase'),
    )!;

    expect(button.disabled).toBe(false);
    button.click();

    http.expectOne({ method: 'POST', url: 'api/projects/4/purchases/9/confirm' }).flush({
      ...existing,
      status: 'confirmed',
    });
    expect(navigate).toHaveBeenCalledWith(['/projects', 4, 'purchases']);
  });

  it('does not offer to confirm while there are unsaved changes', () => {
    open(existing);
    type('batch-0', 'L-2');
    fixture.detectChanges();

    const button = [...root().querySelectorAll('button')].find((b) =>
      b.textContent?.includes('Confirm purchase'),
    )!;
    expect(button.disabled).toBe(true);
    expect(root().textContent).toContain('Save your changes before confirming.');
  });

  it('shows the reason when confirming is refused', () => {
    open(existing);
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.includes('Confirm purchase'))!
      .click();

    http
      .expectOne({ method: 'POST', url: 'api/projects/4/purchases/9/confirm' })
      .flush({ message: 'That location is switched off.' }, { status: 422, statusText: 'x' });
    fixture.detectChanges();

    expect(root().textContent).toContain('That location is switched off.');
  });

  it('does not send a form that is incomplete', () => {
    open();
    submit();

    http.expectNone({ method: 'POST', url: 'api/projects/4/purchases' });
  });

  it('loads a draft with its lines and keeps their ids when saving', () => {
    open(existing);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    expect(root().textContent).toContain('Rate 58.500000, RD$ 176085.00');
    expect((field('invoice') as HTMLInputElement).value).toBe('A-1001');
    expect((field('quantity-0') as HTMLInputElement).value).toBe('20');
    expect((field('edescription-0') as HTMLInputElement).value).toBe('Sea freight');
    type('batch-0', 'L-2');
    submit();

    const request = http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' });
    expect(request.request.body.lines[0]).toMatchObject({
      id: 31,
      batch_number: 'L-2',
      location_id: 21,
    });
    expect(request.request.body.expenses[0]).toMatchObject({ id: 41, amount: 12500 });
    request.flush(existing);
    expect(navigate).toHaveBeenCalled();
  });

  it('shows the reason the server gives next to the line it is about', () => {
    open(existing);
    submit();

    http
      .expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' })
      .flush(
        { message: 'invalid', errors: { 'lines.0.expiry_date': ['This product tracks expiry.'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().querySelector('.line')?.textContent).toContain('This product tracks expiry.');
  });

  it('lets an admin fix the rate of a dollar purchase and shows the pesos', () => {
    open({ ...existing, rate_overridden: true, exchange_rate: '60.250000' }, ['exchange_rate.set']);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    expect((field('rate') as HTMLInputElement).value).toBe('60.25');
    expect(root().textContent).toContain('RD$ 181352.50'); // 3010 x 60.25
    type('rate', '61');
    submit();

    const request = http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' });
    expect(request.request.body.exchange_rate).toBe(61);
    request.flush(existing);
    expect(navigate).toHaveBeenCalled();
  });

  it('does not offer the rate to someone who cannot set it, nor send it', () => {
    open(existing);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);

    expect(root().querySelector('#rate')).toBeNull();
    expect(root().textContent).toContain('RD$ 176085.00'); // at the stored rate of 58.5
    submit();

    const request = http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' });
    expect('exchange_rate' in request.request.body).toBe(false);
    request.flush(existing);
    expect(navigate).toHaveBeenCalled();
  });

  it('shows a purchase that cannot be changed read-only', () => {
    open({ ...existing, status: 'confirmed', number: 'PUR-000001', editable: false });

    expect(root().textContent).toContain('This purchase can no longer be changed.');
    expect(root().querySelector('button[type="submit"]')).toBeNull();
    expect(field('invoice').disabled).toBe(true);
    expect(root().querySelector('button[aria-label="Remove line 1"]')).toBeNull();
  });

  it('voids a confirmed purchase with a reason when allowed', () => {
    open({ ...existing, status: 'confirmed', number: 'PUR-000001', editable: false }, [
      'purchases.void',
    ]);
    [...root().querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Void')!.click();
    fixture.detectChanges();
    const input = root().querySelector(
      'input[placeholder="Reason for voiding"]',
    ) as HTMLInputElement;
    input.value = 'Wrong supplier';
    input.dispatchEvent(new Event('input'));
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.trim() === 'Confirm void')!
      .click();

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/purchases/9/void' });
    expect(request.request.body).toEqual({ reason: 'Wrong supplier' });
    request.flush({
      ...existing,
      status: 'voided',
      editable: false,
      voided: { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Wrong supplier' },
    });
    fixture.detectChanges();

    expect(root().textContent).toContain('Voided: Wrong supplier');
  });

  it('does not offer to void without the permission', () => {
    open({ ...existing, status: 'confirmed', number: 'PUR-000001', editable: false });

    expect(
      [...root().querySelectorAll('button')].some((b) => b.textContent?.trim() === 'Void'),
    ).toBe(false);
  });

  it('lets an admin correct a confirmed purchase: opens the form, asks why and sends it all', () => {
    const confirmed = {
      ...existing,
      status: 'confirmed' as const,
      number: 'PUR-000001',
      editable: false,
    };
    open(confirmed, ['purchases.correct']);
    expect(field('invoice').disabled).toBe(true);

    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.trim() === 'Correct this purchase')!
      .click();
    fixture.detectChanges();
    expect(field('invoice').disabled).toBe(false);
    expect(root().textContent).toContain('Correcting takes the goods out');

    type('invoice', 'A-1001-FIXED');
    type('correct-reason', 'Supplier invoice was wrong');
    submit();

    const request = http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9/correct' });
    expect((request.request.body as { reason: string; supplier_invoice: string }).reason).toBe(
      'Supplier invoice was wrong',
    );
    expect((request.request.body as { supplier_invoice: string }).supplier_invoice).toBe(
      'A-1001-FIXED',
    );
    request.flush({
      ...confirmed,
      supplier_invoice: 'A-1001-FIXED',
      corrected: { at: '2026-12-08T12:00:00Z', by: 'Ana', reason: 'Supplier invoice was wrong' },
    });
    fixture.detectChanges();

    expect(root().textContent).toContain('Corrected: Supplier invoice was wrong');
    expect(field('invoice').disabled).toBe(true);
  });

  it('does not send a correction without a reason', () => {
    open({ ...existing, status: 'confirmed', number: 'PUR-000001', editable: false }, [
      'purchases.correct',
    ]);
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.trim() === 'Correct this purchase')!
      .click();
    fixture.detectChanges();
    submit();
    fixture.detectChanges();

    http.expectNone({ method: 'PUT', url: 'api/projects/4/purchases/9/correct' });
    expect(root().textContent).toContain('Say why you correct it');
  });

  it('does not offer to correct without the permission', () => {
    open({ ...existing, status: 'confirmed', number: 'PUR-000001', editable: false });
    expect(
      [...root().querySelectorAll('button')].some((b) =>
        b.textContent?.includes('Correct this purchase'),
      ),
    ).toBe(false);
  });
});
