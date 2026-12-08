import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Kardex } from './stock-api';
import { StockKardexPage } from './stock-kardex-page';

const place = { id: 1, name: 'General', warehouse: 'Main' };
const kardex: Kardex = {
  product: { id: 7, code: 'FUN-001', name: 'Copper fungicide' },
  data: [
    {
      id: 3,
      created_at: '2026-12-08T10:03:00Z',
      type: 'shrinkage',
      quantity: '-2.000',
      balance: '40.000',
      batch: { id: 11, batch_number: 'L1' },
      location: place,
      note: 'Past date',
      created_by: 'Ana',
    },
    {
      id: 1,
      created_at: '2026-12-08T10:01:00Z',
      type: 'receipt',
      quantity: '50.000',
      balance: '50.000',
      batch: { id: 11, batch_number: 'L1' },
      location: place,
      note: null,
      created_by: 'Ana',
    },
  ],
  meta: { current_page: 1, last_page: 2, per_page: 25, total: 27 },
};

describe('StockKardexPage', () => {
  let fixture: ComponentFixture<StockKardexPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const kardexRequests = () =>
    http.match((r) => r.url === 'api/projects/4/stock/products/7/kardex');

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [StockKardexPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4', productId: '7' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(StockKardexPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/warehouses').flush([
      { id: 1, name: 'Main', description: null, is_default: true, active: true, is_mine: true },
      { id: 2, name: 'Annex', description: null, is_default: false, active: true, is_mine: false },
    ]);
    kardexRequests()[0].flush(kardex);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows each movement with its signed quantity and the balance after it', () => {
    expect(root().querySelector('h1')?.textContent).toContain('Kardex of Copper fungicide');
    expect(root().textContent).toContain('Shrinkage');
    expect(root().textContent).toContain('-2.000');
    expect(root().textContent).toContain('+50.000');
    expect(root().textContent).toContain('40.000');
    expect(root().textContent).toContain('Past date');
  });

  it('asks again for one warehouse when it is chosen', () => {
    const select = root().querySelector('#warehouse') as HTMLSelectElement;
    select.value = '2';
    select.dispatchEvent(new Event('change'));

    const request = kardexRequests()[0];
    expect(request.request.params.get('warehouse_id')).toBe('2');
    request.flush({ ...kardex, data: [] });
    fixture.detectChanges();
    expect(root().textContent).toContain('This product has no movements yet.');
  });

  it('pages through the movements', () => {
    const next = [...root().querySelectorAll('button')].find((b) =>
      b.textContent?.includes('Next'),
    )!;
    next.click();

    const request = kardexRequests()[0];
    expect(request.request.params.get('page')).toBe('2');
    request.flush({ ...kardex, meta: { ...kardex.meta, current_page: 2 } });
  });

  it('shows an error when the kardex cannot be loaded', () => {
    const select = root().querySelector('#warehouse') as HTMLSelectElement;
    select.value = '1';
    select.dispatchEvent(new Event('change'));
    kardexRequests()[0].flush(null, { status: 500, statusText: 'x' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
