import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { StockDetail, StockPage as Page, StockTransfer, StockTransferPage } from './stock-api';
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
      in_transit: '0.000',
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
const warehouses = [
  { id: 1, name: 'Main', description: null, is_default: true, active: true, is_mine: true },
  { id: 2, name: 'Annex', description: null, is_default: false, active: true, is_mine: false },
];
const moved: StockTransfer = {
  id: 1,
  created_at: '2026-12-08T10:00:00Z',
  product: { id: 7, code: 'FUN-001', name: 'Copper fungicide' },
  batch: { id: 11, batch_number: 'L1', expiry_date: '2027-06-01' },
  from: { id: 1, name: 'General', warehouse: 'Main' },
  status: 'completed',
  to: { id: 2, name: 'Aisle 1', warehouse: 'Main' },
  to_warehouse: { id: 1, name: 'Main' },
  received_at: null,
  received_by: null,
  quantity: '5.000',
  note: 'Tidy up',
  voided: null,
  created_by: { id: 1, name: 'Ana' },
};
/** Twenty bottles sent to the annex that nobody has received yet. */
const onTheWay: StockTransfer = {
  ...moved,
  id: 2,
  status: 'in_transit',
  to: null,
  to_warehouse: { id: 2, name: 'Annex' },
  quantity: '20.000',
  note: null,
};
const history: StockTransferPage = {
  data: [moved],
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
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
    transitRequest().flush({ ...history, data: waiting });
    http.expectOne((r) => r.url === 'api/projects/4/stock').flush(summary);
    http.expectOne('api/projects/4/locations').flush(locations);
    historyRequest().flush(history);
    fixture.detectChanges();
  }
  /** What the screen asks for goods in transit, and for the history. */
  const transitRequest = () =>
    http.expectOne(
      (r) => r.url === 'api/projects/4/stock/transfers' && r.params.get('status') === 'in_transit',
    );
  const historyRequest = () =>
    http.expectOne((r) => r.url === 'api/projects/4/stock/transfers' && !r.params.has('status'));
  /** Goods in transit the screen starts with; the tests that need some set it. */
  let waiting: StockTransfer[] = [];
  beforeEach(() => (waiting = []));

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
    historyRequest().flush(history);
    transitRequest().flush({ ...history, data: [] });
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

  it('sends a batch to another warehouse, where it stays in transit', () => {
    open();
    choose('product', 'FUN-001');
    http.expectOne('api/projects/4/stock/products/7').flush(detail);
    fixture.detectChanges();
    choose('batch', 'L1');
    choose('destination', 'another warehouse');
    // Only the other warehouse is offered, and a place is no longer asked for.
    const options = [...(field('to-warehouse') as unknown as HTMLSelectElement).options].map(
      (o) => o.text,
    );
    expect(options.some((t) => t.includes('Annex'))).toBe(true);
    expect(options.some((t) => t.includes('Main'))).toBe(false);
    expect(root().querySelector('#to')).toBeNull();
    choose('to-warehouse', 'Annex');
    field('quantity').value = '20';
    field('quantity').dispatchEvent(new Event('input'));
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/stock/shipments' });
    expect(request.request.body).toEqual({
      batch_id: 11,
      from_location_id: 1,
      to_warehouse_id: 2,
      quantity: 20,
      note: null,
    });
    request.flush(onTheWay);
    http.expectOne('api/projects/4/stock/products/7').flush(detail);
    historyRequest().flush(history);
    transitRequest().flush({ ...history, data: [onTheWay] });
  });

  it('lists goods in transit and receives them into a place of the destination', () => {
    waiting = [onTheWay];
    open();

    expect(root().textContent).toContain('In transit');
    expect(root().querySelector('#land-2')).not.toBeNull();
    const landing = root().querySelector('#land-2') as HTMLSelectElement;
    landing.value = '4'; // the General location of the annex
    landing.dispatchEvent(new Event('change'));
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes('Receive'))!.click();

    const request = http.expectOne({
      method: 'POST',
      url: 'api/projects/4/stock/transfers/2/receive',
    });
    expect(request.request.body).toEqual({ location_id: 4 });
    request.flush({ ...onTheWay, status: 'received' });
    transitRequest().flush({ ...history, data: [] });
    historyRequest().flush(history);
  });

  it('calls goods in transit back', () => {
    waiting = [onTheWay];
    open();
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.includes('Call back'))!
      .click();

    const request = http.expectOne({
      method: 'POST',
      url: 'api/projects/4/stock/transfers/2/cancel',
    });
    expect(request.request.body).toEqual({ location_id: null });
    request.flush({ ...onTheWay, status: 'cancelled' });
    transitRequest().flush({ ...history, data: [] });
    historyRequest().flush(history);
  });

  it('does not show the form to someone who cannot move stock', () => {
    open([]);

    expect(root().querySelector('form')).toBeNull();
    expect(root().textContent).toContain('Moves made');
  });

  it('voids a made transfer with a reason and reads the lists again', () => {
    open();
    [...root().querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Void')!.click();
    fixture.detectChanges();
    const input = root().querySelector(
      'input[placeholder="Reason for voiding"]',
    ) as HTMLInputElement;
    input.value = 'Wrong aisle';
    input.dispatchEvent(new Event('input'));
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.trim() === 'Confirm void')!
      .click();

    const request = http.expectOne({
      method: 'POST',
      url: 'api/projects/4/stock/transfers/1/void',
    });
    expect(request.request.body).toEqual({ reason: 'Wrong aisle' });
    request.flush({ ...moved, status: 'voided' });
    transitRequest().flush({ ...history, data: [] });
    historyRequest().flush(history);
  });

  it('shows a voided transfer with its reason and no void button', () => {
    TestBed.configureTestingModule({
      imports: [StockTransfersPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        { provide: ProjectPermissions, useValue: { can: () => true } },
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(StockTransfersPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
    transitRequest().flush({ ...history, data: [] });
    http.expectOne((r) => r.url === 'api/projects/4/stock').flush(summary);
    http.expectOne('api/projects/4/locations').flush(locations);
    historyRequest().flush({
      ...history,
      data: [
        {
          ...moved,
          status: 'voided',
          voided: { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Wrong aisle' },
        },
      ],
    });
    fixture.detectChanges();

    expect(root().textContent).toContain('Voided: Wrong aisle');
    expect(
      [...root().querySelectorAll('button')].some((b) => b.textContent?.trim() === 'Void'),
    ).toBe(false);
  });

  it('lets an admin delete a voided transfer after confirming', () => {
    TestBed.configureTestingModule({
      imports: [StockTransfersPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        { provide: ProjectPermissions, useValue: { can: () => true } },
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(StockTransfersPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/warehouses').flush(warehouses);
    transitRequest().flush({ ...history, data: [] });
    http.expectOne((r) => r.url === 'api/projects/4/stock').flush(summary);
    http.expectOne('api/projects/4/locations').flush(locations);
    historyRequest().flush({
      ...history,
      data: [
        {
          ...moved,
          status: 'voided',
          voided: { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Wrong aisle' },
        },
      ],
    });
    fixture.detectChanges();

    const click = (text: string) =>
      [...root().querySelectorAll('button')].find((b) => b.textContent?.trim() === text)!.click();
    click('Delete');
    fixture.detectChanges();
    click('Confirm delete');

    http
      .expectOne({ method: 'DELETE', url: 'api/projects/4/stock/transfers/1' })
      .flush(null, { status: 204, statusText: 'No Content' });
    transitRequest().flush({ ...history, data: [] });
    historyRequest().flush({ ...history, data: [] });
  });
});
