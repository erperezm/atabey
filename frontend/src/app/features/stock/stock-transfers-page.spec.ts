import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { StockDetail, StockPage as Page, StockTransferPage } from './stock-api';
import { StockTransfersPage } from './stock-transfers-page';

const product = { id: 7, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' };
const summary: Page = {
  data: [
    {
      product,
      quantity: '50.000',
      min_stock: '0.000',
      low: false,
      next_expiry: null,
      warehouses: [],
    },
  ],
  meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
};
const detail: StockDetail = {
  product,
  batches: [
    {
      id: 11,
      batch_number: 'L1',
      expiry_date: '2027-06-01',
      expired: false,
      quantity: '50.000',
      locations: [
        {
          location_id: 1,
          location: 'General',
          warehouse_id: 1,
          warehouse: 'Main',
          quantity: '50.000',
        },
      ],
    },
  ],
};
const locations = [
  { id: 1, warehouse_id: 1, name: 'General', description: null, is_default: true, active: true },
  { id: 2, warehouse_id: 1, name: 'Aisle 1', description: null, is_default: false, active: true },
  {
    id: 3,
    warehouse_id: 1,
    name: 'Old shelf',
    description: null,
    is_default: false,
    active: false,
  },
  { id: 4, warehouse_id: 2, name: 'General', description: null, is_default: true, active: true },
];
const history: StockTransferPage = {
  data: [
    {
      id: 1,
      created_at: '2026-12-08T10:00:00Z',
      product: { id: 7, code: 'FUN-001', name: 'Copper fungicide' },
      batch: { id: 11, batch_number: 'L1', expiry_date: '2027-06-01' },
      from: { id: 1, name: 'General', warehouse: 'Main' },
      to: { id: 2, name: 'Aisle 1', warehouse: 'Main' },
      quantity: '5.000',
      note: 'Tidy up',
      created_by: { id: 1, name: 'Ana' },
    },
  ],
  meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
};

describe('StockTransfersPage', () => {
  let fixture: ComponentFixture<StockTransfersPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;
  const choose = (id: string, text: string) => {
    const select = field(id) as unknown as HTMLSelectElement;
    select.value = [...select.options].find((o) => o.text.includes(text))!.value;
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();
  };

  function open(allowed: string[] = ['stock.transfer']) {
    TestBed.configureTestingModule({
      imports: [StockTransfersPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        { provide: ProjectPermissions, useValue: { can: (p: string) => allowed.includes(p) } },
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(StockTransfersPage);
    fixture.detectChanges();
    http.expectOne((r) => r.url === 'api/projects/4/stock').flush(summary);
    http.expectOne('api/projects/4/locations').flush(locations);
    http.expectOne((r) => r.url === 'api/projects/4/stock/transfers').flush(history);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the moves made', () => {
    open();

    expect(root().textContent).toContain('Main / Aisle 1');
    expect(root().textContent).toContain('Tidy up');
    expect(root().textContent).toContain('Ana');
  });

  it('offers only the active places of the same warehouse as the origin, other than it', () => {
    open();
    choose('product', 'FUN-001');
    http.expectOne('api/projects/4/stock/products/7').flush(detail);
    fixture.detectChanges();
    choose('batch', 'L1');

    // The batch is in one place, so it is the origin already.
    expect((field('from') as unknown as HTMLSelectElement).selectedOptions[0].text).toContain(
      'Main / General',
    );
    const options = [...(field('to') as unknown as HTMLSelectElement).options].map((o) => o.text);
    expect(options.some((t) => t.includes('Aisle 1'))).toBe(true);
    expect(options.some((t) => t.includes('Old shelf'))).toBe(false); // switched off
    expect(options.some((t) => t.includes('General'))).toBe(false); // the origin itself
    expect(root().textContent).toContain('Up to 50 can be moved.');
  });

  it('sends the move and reads the batches again', () => {
    open();
    choose('product', 'FUN-001');
    http.expectOne('api/projects/4/stock/products/7').flush(detail);
    fixture.detectChanges();
    choose('batch', 'L1');
    choose('to', 'Aisle 1');
    field('quantity').value = '20';
    field('quantity').dispatchEvent(new Event('input'));
    field('note').value = ' Tidy up ';
    field('note').dispatchEvent(new Event('input'));
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/stock/transfers' });
    expect(request.request.body).toEqual({
      batch_id: 11,
      from_location_id: 1,
      to_location_id: 2,
      quantity: 20,
      note: 'Tidy up',
    });
    request.flush(history.data[0]);
    http.expectOne('api/projects/4/stock/products/7').flush(detail);
    http.expectOne((r) => r.url === 'api/projects/4/stock/transfers').flush(history);
  });

  it('shows the reason the server gives next to the field', () => {
    open();
    choose('product', 'FUN-001');
    http.expectOne('api/projects/4/stock/products/7').flush(detail);
    fixture.detectChanges();
    choose('batch', 'L1');
    choose('to', 'Aisle 1');
    field('quantity').value = '99';
    field('quantity').dispatchEvent(new Event('input'));
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    http
      .expectOne({ method: 'POST', url: 'api/projects/4/stock/transfers' })
      .flush(
        { message: 'x', errors: { quantity: ['There is not enough stock.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().textContent).toContain('There is not enough stock.');
  });

  it('does not show the form to someone who cannot move stock', () => {
    open([]);

    expect(root().querySelector('form')).toBeNull();
    expect(root().textContent).toContain('Moves made');
  });
});
