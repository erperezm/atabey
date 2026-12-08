import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { PurchaseProfitabilityPage } from './purchase-profitability-page';
import { PurchaseProfitability } from './reports-api';

const row: PurchaseProfitability = {
  purchase: {
    id: 1,
    number: 1,
    reference: 'PUR-000001',
    date: '2026-12-05',
    supplier: 'Agro Import SRL',
    origin: null,
  },
  received_quantity: '20.000',
  invested: '3000.00',
  sold_quantity: '5.000',
  sales: '1000.00',
  cost_of_sales: '750.00',
  profit: '250.00',
  margin: '25.00',
  stock_quantity: '13.000',
  stock_value: '1950.00',
  lost_quantity: '2.000',
  lost_cost: '300.00',
  batches: [],
};

describe('PurchaseProfitabilityPage', () => {
  let fixture: ComponentFixture<PurchaseProfitabilityPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [PurchaseProfitabilityPage, translocoTesting],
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
    fixture = TestBed.createComponent(PurchaseProfitabilityPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows what each purchase invested, sold, earned, left and lost', () => {
    http.expectOne('api/projects/4/reports/purchase-profitability').flush({ data: [row] });
    fixture.detectChanges();

    const cells = root().querySelector('tbody tr')!.textContent!;
    expect(cells).toContain('PUR-000001');
    for (const text of ['3000.00', '1000.00', '750.00', '250.00', '25.00%', '1950.00', '300.00']) {
      expect(cells).toContain(text);
    }
  });

  it('shows a loss in red and a missing margin as a dash', () => {
    http
      .expectOne('api/projects/4/reports/purchase-profitability')
      .flush({ data: [{ ...row, profit: '-50.00', margin: null }] });
    fixture.detectChanges();

    expect(root().querySelector('td.negative')!.textContent).toContain('-50.00');
    expect(root().querySelector('tbody tr')!.textContent).toContain('—');
  });

  it('asks for the range typed', () => {
    http.expectOne('api/projects/4/reports/purchase-profitability').flush({ data: [] });
    fixture.detectChanges();

    const from = root().querySelector<HTMLInputElement>('#from')!;
    from.value = '2026-12-01';
    from.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    http
      .expectOne('api/projects/4/reports/purchase-profitability?from=2026-12-01')
      .flush({ data: [row] });
  });

  it('says so when the report cannot be loaded', () => {
    http
      .expectOne('api/projects/4/reports/purchase-profitability')
      .flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });
});
