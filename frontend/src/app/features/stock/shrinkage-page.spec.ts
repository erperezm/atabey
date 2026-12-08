import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Shrinkage, ShrinkageList as Page } from './shrinkage-api';
import { ShrinkagePage } from './shrinkage-page';
import { StockDetail, StockPage } from './stock-api';

const product = { id: 7, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' };
const summary: StockPage = {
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
const reasons = [
  { id: 1, name: 'Expired' },
  { id: 2, name: 'Damaged' },
];
const written: Shrinkage = {
  id: 1,
  created_at: '2026-12-08T10:00:00Z',
  batch: { id: 11, batch_number: 'L1', expiry_date: '2027-06-01', product },
  location: { id: 1, name: 'General', warehouse: { id: 1, name: 'Main' } },
  reason: { id: 1, name: 'Expired' },
  quantity: '3.500',
  note: null,
  voided: null,
  created_by: 'Ana',
  unit_cost: '10.0000',
  total_cost: '35.00',
};
const history: Page = {
  data: [written],
  meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
};

describe('ShrinkagePage', () => {
  let fixture: ComponentFixture<ShrinkagePage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;
  const choose = (id: string, text: string) => {
    const select = field(id) as unknown as HTMLSelectElement;
    select.value = [...select.options].find((o) => o.text.includes(text))!.value;
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();
  };

  function open(allowed: string[] = ['stock.shrink', 'cost.view']) {
    TestBed.configureTestingModule({
      imports: [ShrinkagePage, translocoTesting],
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
    fixture = TestBed.createComponent(ShrinkagePage);
    fixture.detectChanges();
    http.expectOne((r) => r.url === 'api/projects/4/stock').flush(summary);
    http.expectOne('api/projects/4/shrinkage-reasons').flush(reasons);
    http.expectOne((r) => r.url === 'api/projects/4/stock/shrinkages').flush(history);
    fixture.detectChanges();
  }

  function pickBatch() {
    choose('product', 'FUN-001');
    http.expectOne('api/projects/4/stock/products/7').flush(detail);
    fixture.detectChanges();
    choose('batch', 'L1');
  }

  afterEach(() => http.verify());

  it('lists what was written off with its cost for those who see costs', () => {
    open();

    expect(root().textContent).toContain('Expired');
    expect(root().textContent).toContain('Main / General');
    expect(root().textContent).toContain('35.00');
  });

  it('hides the cost from those who may not see it, and the form from those who may not write off', () => {
    open([]);

    expect(root().textContent).not.toContain('35.00');
    expect(root().querySelector('form')).toBeNull();
  });

  it('offers the project reasons and the stock the place holds', () => {
    open();
    pickBatch();

    const options = [...(field('reason') as unknown as HTMLSelectElement).options].map(
      (o) => o.text,
    );
    expect(options.some((t) => t.includes('Damaged'))).toBe(true);
    expect(root().textContent).toContain('Up to 50 can be written off.');
  });

  it('sends the write-off and reads the batches and the list again', () => {
    open();
    pickBatch();
    choose('reason', 'Expired');
    field('quantity').value = '3.5';
    field('quantity').dispatchEvent(new Event('input'));
    field('note').value = ' Past date ';
    field('note').dispatchEvent(new Event('input'));
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/stock/shrinkages' });
    expect(request.request.body).toEqual({
      batch_id: 11,
      location_id: 1,
      shrinkage_reason_id: 1,
      quantity: 3.5,
      note: 'Past date',
    });
    request.flush(written);
    http.expectOne('api/projects/4/stock/products/7').flush(detail);
    http.expectOne((r) => r.url === 'api/projects/4/stock/shrinkages').flush(history);
  });

  it('does not send without a reason', () => {
    open();
    pickBatch();
    field('quantity').value = '1';
    field('quantity').dispatchEvent(new Event('input'));
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    http.expectNone({ method: 'POST', url: 'api/projects/4/stock/shrinkages' });
  });

  it('shows the reason the server gives next to the field', () => {
    open();
    pickBatch();
    choose('reason', 'Expired');
    field('quantity').value = '60';
    field('quantity').dispatchEvent(new Event('input'));
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

    http
      .expectOne({ method: 'POST', url: 'api/projects/4/stock/shrinkages' })
      .flush(
        { errors: { quantity: ['There is not enough stock.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().textContent).toContain('There is not enough stock.');
  });
  it('voids a write-off with a reason and reads the stock and the list again', () => {
    open();
    const button = [...root().querySelectorAll('button')].find(
      (b) => b.textContent?.trim() === 'Void',
    )!;
    button.click();
    fixture.detectChanges();
    const reason = root().querySelector(
      'input[placeholder="Reason for voiding"]',
    ) as HTMLInputElement;
    reason.value = ' Counted wrong ';
    reason.dispatchEvent(new Event('input'));
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.trim() === 'Confirm void')!
      .click();

    const request = http.expectOne({
      method: 'POST',
      url: 'api/projects/4/stock/shrinkages/1/void',
    });
    expect(request.request.body).toEqual({ reason: 'Counted wrong' });
    request.flush({
      ...written,
      voided: { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Counted wrong' },
    });
    http.expectOne((r) => r.url === 'api/projects/4/stock/shrinkages').flush(history);
  });

  it('does not void without a reason', () => {
    open();
    [...root().querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Void')!.click();
    fixture.detectChanges();
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.trim() === 'Confirm void')!
      .click();
    fixture.detectChanges();

    http.expectNone({ method: 'POST', url: 'api/projects/4/stock/shrinkages/1/void' });
    expect(root().textContent).toContain('Say why you void it');
  });

  it('shows a voided write-off with its reason and no void button', () => {
    TestBed.configureTestingModule({
      imports: [ShrinkagePage, translocoTesting],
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
    fixture = TestBed.createComponent(ShrinkagePage);
    fixture.detectChanges();
    http.expectOne((r) => r.url === 'api/projects/4/stock').flush(summary);
    http.expectOne('api/projects/4/shrinkage-reasons').flush(reasons);
    http
      .expectOne((r) => r.url === 'api/projects/4/stock/shrinkages')
      .flush({
        ...history,
        data: [
          {
            ...written,
            voided: { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Counted wrong' },
          },
        ],
      });
    fixture.detectChanges();

    expect(root().textContent).toContain('Voided: Counted wrong');
    expect(
      [...root().querySelectorAll('button')].some((b) => b.textContent?.trim() === 'Void'),
    ).toBe(false);
  });

  it('lets an admin delete a voided write-off after confirming', () => {
    TestBed.configureTestingModule({
      imports: [ShrinkagePage, translocoTesting],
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
    fixture = TestBed.createComponent(ShrinkagePage);
    fixture.detectChanges();
    http.expectOne((r) => r.url === 'api/projects/4/stock').flush(summary);
    http.expectOne('api/projects/4/shrinkage-reasons').flush(reasons);
    http
      .expectOne((r) => r.url === 'api/projects/4/stock/shrinkages')
      .flush({
        ...history,
        data: [
          {
            ...written,
            voided: { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Counted wrong' },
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
      .expectOne({ method: 'DELETE', url: 'api/projects/4/stock/shrinkages/1' })
      .flush(null, { status: 204, statusText: 'No Content' });
    http
      .expectOne((r) => r.url === 'api/projects/4/stock/shrinkages')
      .flush({ ...history, data: [] });
  });
});
