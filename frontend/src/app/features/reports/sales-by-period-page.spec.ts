import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { SalesByPeriod } from './reports-api';
import { SalesByPeriodPage } from './sales-by-period-page';

const report: SalesByPeriod = {
  period: { from: '2026-12-01', to: '2026-12-09', days: 9 },
  granularity: 'day',
  rows: [
    { period: '2026-12-05', sales: '1600.00', cost: '1200.00', profit: '400.00', margin: '25.00' },
  ],
  total: { sales: '1600.00', cost: '1200.00', profit: '400.00', margin: '25.00' },
  previous: { sales: '800.00', cost: '700.00', profit: '100.00', margin: '12.50' },
};

describe('SalesByPeriodPage', () => {
  let fixture: ComponentFixture<SalesByPeriodPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const url = 'api/projects/4/reports/sales-by-period?preset=this_month&granularity=day';

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [SalesByPeriodPage, translocoTesting],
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
    fixture = TestBed.createComponent(SalesByPeriodPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows the buckets, the total and the period before', () => {
    http.expectOne(url).flush(report);
    fixture.detectChanges();

    expect(root().querySelector('.buckets tbody tr')!.textContent).toContain('2026-12-05');
    expect(root().querySelector('.total')!.textContent).toContain('1600.00');
    expect(root().querySelector('.previous')!.textContent).toContain('800.00');
    expect(root().querySelector('.change')!.textContent).toContain('+300.00');
  });

  it('asks again with the range and grouping chosen', () => {
    http.expectOne(url).flush(report);
    fixture.detectChanges();

    const group = root().querySelector<HTMLSelectElement>('#granularity')!;
    group.value = 'month';
    group.dispatchEvent(new Event('change'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    http
      .expectOne('api/projects/4/reports/sales-by-period?preset=this_month&granularity=month')
      .flush({ ...report, granularity: 'month' });
  });

  it('says so when the report cannot be loaded', () => {
    http.expectOne(url).flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });
});
