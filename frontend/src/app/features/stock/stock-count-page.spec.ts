import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { CountSheet, StockCount, StockCountList as Page } from './stock-api';
import { StockCountPage } from './stock-count-page';

const sheet: CountSheet = {
  warehouse: { id: 1, name: 'Main' },
  data: [
    {
      batch: { id: 11, batch_number: 'L1', expiry_date: '2027-06-01' },
      product: { id: 7, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' },
      location: { id: 1, name: 'General' },
      system: '50.000',
    },
    {
      batch: { id: 12, batch_number: 'L2', expiry_date: null },
      product: { id: 8, code: 'SEE-001', name: 'Corn seed', unit: 'Bag' },
      location: { id: 1, name: 'General' },
      system: '10.000',
    },
  ],
};
const made: StockCount = {
  id: 1,
  created_at: '2026-12-08T10:00:00Z',
  warehouse: { id: 1, name: 'Main' },
  reason: 'Year-end count',
  created_by: 'Ana',
  lines: [
    {
      batch: { id: 11, batch_number: 'L1' },
      product: { id: 7, code: 'FUN-001', name: 'Copper fungicide' },
      location: { id: 1, name: 'General' },
      system: '50.000',
      counted: '47.000',
      difference: '-3.000',
      difference_cost: '-30.00',
    },
  ],
};
const history: Page = {
  data: [made],
  meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
};

describe('StockCountPage', () => {
  let fixture: ComponentFixture<StockCountPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const type = (el: HTMLInputElement, value: string) => {
    el.value = value;
    el.dispatchEvent(new Event('input'));
    fixture.detectChanges();
  };
  const inputs = () => [...root().querySelectorAll<HTMLInputElement>('td input')];

  beforeEach(async () => {
    TestBed.configureTestingModule({
      imports: [StockCountPage, translocoTesting],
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
    fixture = TestBed.createComponent(StockCountPage);
    fixture.detectChanges();
    http
      .expectOne('api/projects/4/warehouses')
      .flush([
        { id: 1, name: 'Main', description: null, is_default: true, active: true, is_mine: true },
      ]);
    http.expectOne((r) => r.url === 'api/projects/4/stock/counts').flush(history);
    fixture.detectChanges();
    const select = root().querySelector('#warehouse') as HTMLSelectElement;
    select.value = '1';
    select.dispatchEvent(new Event('change'));
    http.expectOne((r) => r.url === 'api/projects/4/stock/counts/sheet').flush(sheet);
    fixture.detectChanges();
    await fixture.whenStable();
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('lists the past counts', () => {
    expect(root().textContent).toContain('Year-end count');
    expect(root().textContent).toContain('-30.00');
  });

  it('shows the difference as soon as a number is typed', () => {
    type(inputs()[0], '47');

    expect(root().textContent).toContain('-3');
    expect(root().textContent).toContain('1 rows counted, 1 with a difference.');
  });

  it('does not apply without a counted row and a reason', () => {
    const apply = () =>
      [...root().querySelectorAll('button')].find((b) => b.textContent?.includes('Apply count'))!;
    expect(apply().disabled).toBe(true);

    type(inputs()[0], '47');
    expect(apply().disabled).toBe(true);

    type(root().querySelector('#reason') as HTMLInputElement, 'Year-end count');
    expect(apply().disabled).toBe(false);
  });

  it('sends only the rows that were counted, with the reason, and reads the sheet again', () => {
    type(inputs()[0], '47');
    type(root().querySelector('#reason') as HTMLInputElement, ' Year-end count ');
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.includes('Apply count'))!
      .click();

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/stock/counts' });
    expect(request.request.body).toEqual({
      warehouse_id: 1,
      reason: 'Year-end count',
      lines: [{ batch_id: 11, location_id: 1, counted: 47 }],
    });
    request.flush(made);
    http.expectOne((r) => r.url === 'api/projects/4/stock/counts/sheet').flush(sheet);
    http.expectOne((r) => r.url === 'api/projects/4/stock/counts').flush(history);
  });

  it('shows the reason the server gives when the count is refused', () => {
    type(inputs()[0], '47');
    type(root().querySelector('#reason') as HTMLInputElement, 'Year-end count');
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.includes('Apply count'))!
      .click();

    http
      .expectOne({ method: 'POST', url: 'api/projects/4/stock/counts' })
      .flush({ errors: { reason: ['The reason is required.'] } }, { status: 422, statusText: 'x' });
    fixture.detectChanges();

    expect(root().textContent).toContain('The reason is required.');
  });
});
