import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { InventoryValuationPage } from './inventory-valuation-page';
import { InventoryValuation } from './reports-api';

const valuation: InventoryValuation = {
  total: '3000.00',
  warehouses: [
    { id: 1, name: 'Main', value: '2250.00', in_transit: '0.00' },
    { id: 2, name: 'Annex', value: '750.00', in_transit: '750.00' },
  ],
  rows: [
    {
      warehouse: { id: 1, name: 'Main' },
      product: { id: 1, name: 'Fungicide' },
      batch: { id: 1, number: 'L-1' },
      location: 'General',
      in_transit: false,
      quantity: '15.000',
      unit_cost: '150.0000',
      value: '2250.00',
    },
    {
      warehouse: { id: 2, name: 'Annex' },
      product: { id: 1, name: 'Fungicide' },
      batch: { id: 1, number: 'L-1' },
      location: null,
      in_transit: true,
      quantity: '5.000',
      unit_cost: '150.0000',
      value: '750.00',
    },
  ],
};

describe('InventoryValuationPage', () => {
  let fixture: ComponentFixture<InventoryValuationPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  function open(body: InventoryValuation | null) {
    TestBed.configureTestingModule({
      imports: [InventoryValuationPage, translocoTesting],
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
    fixture = TestBed.createComponent(InventoryValuationPage);
    fixture.detectChanges();
    const request = http.expectOne('api/projects/4/reports/inventory-valuation');
    if (body) request.flush(body);
    else request.flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('shows the value per warehouse, the total and each line', () => {
    open(valuation);

    expect(root().querySelector('.summary tfoot')!.textContent).toContain('3000.00');
    expect(root().querySelector('.summary tbody')!.textContent).toContain('750.00');
    const rows = root().querySelectorAll('table:not(.summary) tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[1].textContent).toContain('In transit');
  });

  it('says so when there is no stock', () => {
    open({ rows: [], warehouses: [], total: '0.00' });

    expect(root().textContent).toContain('no stock');
  });

  it('says so when the report cannot be loaded', () => {
    open(null);

    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });
});
