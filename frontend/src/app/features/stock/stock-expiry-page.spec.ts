import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ExpiryList } from './stock-api';
import { StockExpiryPage } from './stock-expiry-page';

const product = { id: 7, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' };
const place = (warehouse: string) => ({
  location_id: 1,
  location: 'General',
  warehouse_id: 1,
  warehouse,
  quantity: '5.000',
});
const list: ExpiryList = {
  warning_days: 30,
  expired_count: 1,
  expiring_count: 1,
  data: [
    {
      batch: { id: 1, batch_number: 'OLD', expiry_date: '2026-12-05' },
      product,
      status: 'expired',
      days_left: -3,
      quantity: '5.000',
      locations: [place('Main')],
    },
    {
      batch: { id: 2, batch_number: 'SOON', expiry_date: '2026-12-18' },
      product,
      status: 'expiring',
      days_left: 10,
      quantity: '5.000',
      locations: [place('Annex')],
    },
  ],
};

describe('StockExpiryPage', () => {
  let fixture: ComponentFixture<StockExpiryPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [StockExpiryPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(StockExpiryPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/warehouses').flush([
      { id: 1, name: 'Main', description: null, is_default: true, active: true, is_mine: true },
      { id: 2, name: 'Annex', description: null, is_default: false, active: true, is_mine: false },
    ]);
  });

  afterEach(() => http.verify());

  it('lists expired and expiring batches with how long ago or how soon', () => {
    http.expectOne((r) => r.url === 'api/projects/4/stock/expiry').flush(list);
    fixture.detectChanges();

    expect(root().textContent).toContain('Expired 3 days ago');
    expect(root().textContent).toContain('In 10 days');
    expect(root().textContent).toContain('Main / General (5.000)');
    expect(root().querySelectorAll('tr.expired').length).toBe(1);
  });

  it('asks again for one warehouse when it is chosen', () => {
    http.expectOne((r) => r.url === 'api/projects/4/stock/expiry').flush(list);
    fixture.detectChanges();

    const select = root().querySelector('#warehouse') as HTMLSelectElement;
    select.value = '2';
    select.dispatchEvent(new Event('change'));

    const request = http.expectOne((r) => r.url === 'api/projects/4/stock/expiry');
    expect(request.request.params.get('warehouse_id')).toBe('2');
    request.flush({ ...list, data: [list.data[1]] });
    fixture.detectChanges();
    expect(root().textContent).not.toContain('Expired 3 days ago');
  });

  it('says so when nothing is about to expire', () => {
    http
      .expectOne((r) => r.url === 'api/projects/4/stock/expiry')
      .flush({ warning_days: 30, expired_count: 0, expiring_count: 0, data: [] });
    fixture.detectChanges();

    expect(root().textContent).toContain('No batch is expired or about to expire.');
  });

  it('shows an error when the batches cannot be loaded', () => {
    http
      .expectOne((r) => r.url === 'api/projects/4/stock/expiry')
      .flush(null, { status: 500, statusText: 'x' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
