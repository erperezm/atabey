import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { StockDetail, StockPage as Page } from './stock-api';
import { StockPage } from './stock-page';

const product = { id: 7, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' };
const summary: Page = {
  data: [
    {
      product,
      quantity: '7.500',
      min_stock: '10.000',
      low: true,
      next_expiry: '2027-01-15',
      in_transit: '0.000',
      warehouses: [
        { warehouse_id: 2, warehouse: 'Annex', quantity: '3.500' },
        { warehouse_id: 1, warehouse: 'Main warehouse', quantity: '4.000' },
      ],
    },
  ],
  meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
};
const detail: StockDetail = {
  product,
  batches: [
    {
      id: 1,
      batch_number: 'OLD',
      expiry_date: '2026-12-01',
      expired: true,
      quantity: '3.000',
      locations: [
        {
          location_id: 1,
          location: 'General',
          warehouse_id: 1,
          warehouse: 'Main warehouse',
          quantity: '3.000',
        },
      ],
    },
  ],
};

/** The summary request, whatever filters and page it carries. */
const listRequest = (r: { url: string }) => r.url === 'api/projects/4/stock';

describe('StockPage', () => {
  let fixture: ComponentFixture<StockPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [StockPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        { provide: ProjectPermissions, useValue: { can: () => false } },
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(StockPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/warehouses').flush([
      {
        id: 1,
        name: 'Main warehouse',
        description: null,
        is_default: true,
        active: true,
        is_mine: true,
      },
      { id: 2, name: 'Annex', description: null, is_default: false, active: true, is_mine: false },
    ]);
    http.expectOne(listRequest).flush(summary);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('lists products with their total, the low-stock mark and the quantity per warehouse', () => {
    const text = root().textContent ?? '';
    expect(text).toContain('Copper fungicide');
    expect(text).toContain('7.500 Bottle');
    expect(text).toContain('Low stock');
    expect(text).toContain('Annex: 3.500');
    expect(text).toContain('2027-01-15');
  });

  it('opens the batches of a product and closes them again', () => {
    const button = root().querySelector('button[aria-label="Batches of Copper fungicide"]');
    (button as HTMLButtonElement).click();
    http.expectOne('api/projects/4/stock/products/7').flush(detail);
    fixture.detectChanges();

    expect(root().querySelector('.detail')?.textContent).toContain('OLD');
    expect(root().querySelector('.detail')?.textContent).toContain('Expired');
    expect(root().querySelector('.detail')?.textContent).toContain(
      'Main warehouse / General: 3.000',
    );

    (button as HTMLButtonElement).click();
    fixture.detectChanges();
    expect(root().querySelector('.detail')).toBeNull();
  });

  it('narrows the summary to the chosen warehouse', () => {
    const select = root().querySelector('#filter-warehouse') as HTMLSelectElement;
    select.value = select.options[2].value; // Annex
    select.dispatchEvent(new Event('change'));

    const request = http.expectOne(listRequest);
    expect(request.request.params.get('warehouse_id')).toBe('2');
    request.flush(summary);
  });

  it('says so when nothing is in stock', () => {
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));
    http.expectOne(listRequest).flush({ data: [], meta: { ...summary.meta, total: 0 } });
    fixture.detectChanges();

    expect(root().textContent).toContain('There is nothing in stock');
  });
});
