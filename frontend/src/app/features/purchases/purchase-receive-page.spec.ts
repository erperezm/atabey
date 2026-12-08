import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Product } from '../catalog/products-api';
import { PurchaseReceivePage } from './purchase-receive-page';
import { Purchase } from './purchases-api';

const unit = { id: 1, name: 'Bottle', symbol: 'btl' };
const box = { id: 3, name: 'Box of 10', factor: '10.000', sale_price: null };
const fungicide = {
  id: 5,
  code: 'FUN-001',
  name: 'Copper fungicide',
  unit,
  tracks_expiry: true,
  active: true,
  packagings: [box],
} as unknown as Product;
const soap = {
  id: 6,
  code: 'SOA-001',
  name: 'Soap',
  unit,
  tracks_expiry: false,
  active: true,
  packagings: [],
} as unknown as Product;
const products = {
  data: [fungicide, soap],
  meta: { current_page: 1, last_page: 1, per_page: 100, total: 2 },
};
const warehouses = [
  { id: 1, name: 'Main', description: null, is_default: true, active: true, is_mine: true },
];
const locations = [
  { id: 10, warehouse_id: 1, name: 'General', description: null, is_default: true, active: true },
];

/** A draft with one line the invoice says is 20 boxes and nothing counted yet. */
const draft = {
  id: 9,
  number: null,
  status: 'draft',
  purchase_date: '2026-12-05',
  supplier: { id: 7, name: 'Agro Import SRL' },
  supplier_invoice: 'A-1001',
  kind: 'container',
  payment_terms: 'cash',
  due_date: null,
  origin: null,
  currency: 'DOP',
  exchange_rate: '1.000000',
  rate_overridden: false,
  proration_method: 'quantity',
  line_count: 1,
  total: '0.00',
  total_dop: '0.00',
  expenses_total_dop: '0.00',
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
      quantity: '0.000',
      expected_quantity: '20.000',
      unit_cost: '150.5000',
      line_total: '0.00',
      line_total_dop: '0.00',
      batch_number: null,
      expiry_date: null,
      location: { id: 10, name: 'General' },
      warehouse: { id: 1, name: 'Main' },
      proration_percent: null,
      base_quantity: '0.000',
      share: '0.00',
      allocated_dop: '0.00',
      original_unit_cost_dop: '15.0500',
      final_unit_cost_dop: '15.0500',
      suggested_price: null,
      expected_margin: null,
      batch_id: null,
    },
  ],
  expenses: [],
} as unknown as Purchase;

describe('PurchaseReceivePage', () => {
  let fixture: ComponentFixture<PurchaseReceivePage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const scan = (code: string) => {
    const field = root().querySelector('#scan') as HTMLInputElement;
    field.value = code;
    (root().querySelector('form.scan') as HTMLFormElement).dispatchEvent(new Event('submit'));
  };
  /** Answers the lookup of a code and the product behind it. */
  const found = (code: string, product: Product, packaging: typeof box | null) => {
    http
      .expectOne((r) => r.url === 'api/projects/4/barcode-lookup' && r.params.get('code') === code)
      .flush({ product, packaging });
    http.expectOne(`api/projects/4/products/${product.id}`).flush(product);
  };
  /** The draft takes the count: answer its save with the draft as it now stands. */
  const saved = (answer: Purchase = draft) =>
    http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' }).flush(answer);

  function open(purchase: Purchase = draft) {
    TestBed.configureTestingModule({
      imports: [PurchaseReceivePage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4', purchaseId: '9' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(PurchaseReceivePage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/purchases/9').flush(purchase);
    http.expectOne((r) => r.url === 'api/projects/4/products').flush(products);
    http.expectOne('api/projects/4/locations').flush(locations);
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('shows the lines of the draft with what the invoice expects', () => {
    open();

    expect(root().textContent).toContain('FUN-001 · Copper fungicide');
    expect(root().querySelector('tbody tr td:nth-child(3)')?.textContent).toContain('20');
    // Nothing counted against 20 expected: a difference to look at before confirming.
    expect(root().querySelector('tr.differs')).not.toBeNull();
    expect(root().textContent).toContain('1 line(s) differ');
  });

  it('adds one for each scan of a packaging already on the draft and saves it', () => {
    open();

    scan('7501');
    found('7501', fungicide, box);
    const first = http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' });
    expect(first.request.body.lines).toHaveLength(1);
    expect(first.request.body.lines[0]).toMatchObject({
      id: 31,
      product_id: 5,
      packaging_id: 3,
      quantity: 1,
      expected_quantity: 20,
    });
    first.flush(draft);
    fixture.detectChanges();

    scan('7501');
    found('7501', fungicide, box);
    expect(
      http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' }).request.body.lines[0]
        .quantity,
    ).toBe(2);
  });

  it('creates a line for a packaging that is not on the draft yet, without an id', () => {
    open();

    scan('7699');
    found('7699', soap, null);
    const request = http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' });

    expect(request.request.body.lines).toHaveLength(2);
    expect(request.request.body.lines[1]).toEqual(
      expect.objectContaining({ product_id: 6, packaging_id: null, quantity: 1, location_id: 10 }),
    );
    expect(request.request.body.lines[1].id).toBeUndefined();
    request.flush(draft);
  });

  it('lets the quantity of the last scan be typed over and saves it', () => {
    open();
    scan('7501');
    found('7501', fungicide, box);
    saved();
    fixture.detectChanges();

    const quantity = root().querySelector('#last-quantity') as HTMLInputElement;
    quantity.value = '20';
    quantity.dispatchEvent(new Event('input'));
    quantity.dispatchEvent(new Event('change'));

    expect(
      http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' }).request.body.lines[0]
        .quantity,
    ).toBe(20);
  });

  it('opens a form for an unknown code and links it without losing the count', () => {
    open();
    scan('9999');
    http
      .expectOne((r) => r.url === 'api/projects/4/barcode-lookup')
      .flush({ message: 'x' }, { status: 404, statusText: 'Not found' });
    fixture.detectChanges();

    expect(root().textContent).toContain('Nothing has the code 9999');
    expect(root().textContent).toContain('FUN-001 · Copper fungicide'); // the count is still there

    const select = root().querySelector('#link-product') as HTMLSelectElement;
    select.value = select.options[2].value;
    select.dispatchEvent(new Event('change'));
    http.expectOne('api/projects/4/products/6').flush(soap);
    fixture.detectChanges();
    const button = [...root().querySelectorAll('button')].find((b) =>
      b.textContent?.includes('Link and count'),
    )!;
    button.click();

    const barcode = http.expectOne({ method: 'POST', url: 'api/projects/4/products/6/barcodes' });
    expect(barcode.request.body).toEqual({ code: '9999', packaging_id: null });
    barcode.flush({ id: 1, code: '9999', packaging_id: null });
    expect(
      http.expectOne({ method: 'PUT', url: 'api/projects/4/purchases/9' }).request.body.lines,
    ).toHaveLength(2);
  });

  it('marks a product that tracks expiry until its date is given', () => {
    open();

    expect(root().textContent).toContain('required');
  });

  it('does not take scans on a draft that cannot be changed', () => {
    open({ ...draft, editable: false } as Purchase);

    expect(root().querySelector('#scan')).toBeNull();
    expect(root().textContent).toContain('can no longer be changed');
  });
});
