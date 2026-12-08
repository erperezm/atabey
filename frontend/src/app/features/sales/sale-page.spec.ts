import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Product } from '../catalog/products-api';
import { SalePage } from './sale-page';

const product = (id: number, name: string, categoryId: number, category: string): Product => ({
  id,
  code: `P-${id}`,
  name,
  category: { id: categoryId, name: category },
  unit: { id: 1, name: 'Bottle', symbol: 'btl' },
  weight_per_unit: null,
  itbis_applies: true,
  tracks_expiry: false,
  min_stock: '0',
  profit_percent: null,
  sale_price: '100.0000',
  active: true,
  photo: null,
});
const products = [
  product(1, 'Fungicide', 1, 'Chemicals'),
  product(2, 'Compost', 2, 'Organic'),
  product(3, 'Herbicide', 1, 'Chemicals'),
];
const preview = {
  lines: [
    { unit_price: '100.0000', discount: '0.00', net: '100.00', itbis: '18.00', total: '118.00' },
  ],
  subtotal: '100.00',
  discount_total: '0.00',
  itbis_total: '18.00',
  total: '118.00',
};

describe('SalePage', () => {
  let fixture: ComponentFixture<SalePage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const cards = () => [...root().querySelectorAll('.card')].map((c) => c.textContent!.trim());
  const tapCard = (name: string) =>
    [...root().querySelectorAll<HTMLButtonElement>('.tap')]
      .find((b) => b.textContent!.includes(name))!
      .click();

  beforeEach(() => {
    vi.useFakeTimers();
    TestBed.configureTestingModule({
      imports: [SalePage, translocoTesting],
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
    fixture = TestBed.createComponent(SalePage);
    fixture.detectChanges();
    http
      .expectOne((r) => r.url.endsWith('projects/4/products'))
      .flush({ data: products, meta: { current_page: 1, last_page: 1, per_page: 100, total: 3 } });
    http
      .expectOne((r) => r.url.endsWith('projects/4/customers'))
      .flush({
        data: [{ id: 7, name: 'Colmado Rosa', active: true }],
        meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
      });
    fixture.detectChanges();
  });

  afterEach(() => {
    http.verify();
    vi.useRealTimers();
  });

  /** Lets the debounce pass and answers the pricing request. */
  async function priced() {
    await vi.advanceTimersByTimeAsync(250);
    http.expectOne((r) => r.url.endsWith('sales/preview')).flush(preview);
    fixture.detectChanges();
  }

  it('shows the products as cards and narrows them by category and search', () => {
    expect(cards().length).toBe(3);

    [...root().querySelectorAll<HTMLButtonElement>('.tabs button')]
      .find((b) => b.textContent!.includes('Organic'))!
      .click();
    fixture.detectChanges();
    expect(cards().length).toBe(1);
    expect(cards()[0]).toContain('Compost');
  });

  it('adds one unit per tap and shows the total the server worked out', async () => {
    tapCard('Fungicide');
    fixture.detectChanges();
    tapCard('Fungicide');
    fixture.detectChanges();
    await vi.advanceTimersByTimeAsync(250);

    const request = http.expectOne((r) => r.url.endsWith('sales/preview'));
    expect(request.request.body).toEqual({
      lines: [{ product_id: 1, packaging_id: null, quantity: '2' }],
    });
    request.flush(preview);
    fixture.detectChanges();

    expect(root().querySelector('summary')!.textContent).toContain('118.00');
    expect(root().querySelector<HTMLInputElement>('#qty-1')!.value).toBe('2');
  });

  it('sells a package when its button is tapped', async () => {
    http.verify();
    fixture.componentInstance['products'].update((all) => [
      { ...all[0], packagings: [{ id: 9, name: 'Box of 10', factor: '10', sale_price: null }] },
      ...all.slice(1),
    ]);
    fixture.detectChanges();

    [...root().querySelectorAll<HTMLButtonElement>('.packagings button')]
      .find((b) => b.textContent!.includes('Box of 10'))!
      .click();
    fixture.detectChanges();
    await vi.advanceTimersByTimeAsync(250);

    expect(http.expectOne((r) => r.url.endsWith('sales/preview')).request.body).toEqual({
      lines: [{ product_id: 1, packaging_id: 9, quantity: '1' }],
    });
    expect(root().querySelector('.packagings .count')!.textContent).toContain('1');
  });

  it('clears the search on the first tap and brings back the full grid', async () => {
    const search = root().querySelector<HTMLInputElement>('#search')!;
    search.value = 'compost';
    search.dispatchEvent(new Event('input'));
    fixture.detectChanges();
    expect(cards().length).toBe(1);

    tapCard('Compost');
    fixture.detectChanges();
    await fixture.whenStable();

    expect(root().querySelector<HTMLInputElement>('#search')!.value).toBe('');
    expect(cards().length).toBe(3);
  });

  it('adds the product of a scanned barcode', async () => {
    const search = root().querySelector<HTMLInputElement>('#search')!;
    search.value = '7701234567890';
    search.dispatchEvent(new Event('input'));
    search.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter' }));

    http
      .expectOne((r) => r.url.endsWith('barcode-lookup'))
      .flush({
        product: {
          id: 2,
          code: 'P-2',
          name: 'Compost',
          unit: { id: 1, name: 'Bottle', symbol: 'btl' },
        },
        packaging: { id: 9, name: 'Box of 10', factor: '10', sale_price: null },
      });
    await vi.advanceTimersByTimeAsync(250);

    expect(http.expectOne((r) => r.url.endsWith('sales/preview')).request.body).toEqual({
      lines: [{ product_id: 2, packaging_id: 9, quantity: '1' }],
    });
  });

  it('processes a cash sale, then starts a clean invoice', async () => {
    tapCard('Fungicide');
    fixture.detectChanges();
    await priced();

    root().querySelector<HTMLButtonElement>('.process')!.click();
    const request = http.expectOne(
      (r) => r.method === 'POST' && r.url.endsWith('projects/4/sales'),
    );
    expect(request.request.body).toMatchObject({
      payment_type: 'cash',
      payment_method: 'cash',
      customer_id: null,
      lines: [{ product_id: 1, packaging_id: null, quantity: '1' }],
    });
    expect(request.request.body.idempotency_key).toBeTruthy();
    request.flush({ id: 1, number: 1, reference: 'INV-000001', total: '118.00' });
    fixture.detectChanges();

    expect(root().querySelector('.lines')!.textContent).toContain('Tap a product');
    expect(root().querySelector('.last a')!.getAttribute('href')).toContain('/sales/1/invoice');
    expect(root().querySelector('.process')!.hasAttribute('disabled')).toBe(true);
  });

  it('will not process a credit sale without a customer', async () => {
    tapCard('Fungicide');
    fixture.detectChanges();
    await priced();

    const credit = root().querySelector<HTMLInputElement>('input[value=credit]')!;
    credit.click();
    fixture.detectChanges();

    expect(root().querySelector('.process')!.hasAttribute('disabled')).toBe(true);
    expect(root().textContent).toContain('needs a customer');
  });

  it('keeps the invoice and says why when processing fails', async () => {
    tapCard('Fungicide');
    fixture.detectChanges();
    await priced();

    root().querySelector<HTMLButtonElement>('.process')!.click();
    http
      .expectOne((r) => r.method === 'POST' && r.url.endsWith('projects/4/sales'))
      .flush(
        { message: 'x', errors: { 'lines.0.quantity': ['Not enough stock of Fungicide.'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')!.textContent).toContain('Not enough stock');
    expect(root().querySelectorAll('.lines li').length).toBe(1);
  });
});
