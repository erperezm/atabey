import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProductProfitabilityPage } from './product-profitability-page';
import { ProductProfitability } from './reports-api';

const row: ProductProfitability = {
  product: { id: 1, code: 'FUN-001', name: 'Fungicide' },
  sold_quantity: '8.000',
  sales: '1600.00',
  cost: '1200.00',
  profit: '400.00',
  margin: '25.00',
};

describe('ProductProfitabilityPage', () => {
  let fixture: ComponentFixture<ProductProfitabilityPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const url = 'api/projects/4/reports/product-profitability';

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [ProductProfitabilityPage, translocoTesting],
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
    fixture = TestBed.createComponent(ProductProfitabilityPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows what each product sold, cost, earned and its margin', () => {
    http.expectOne(url).flush({ data: [row] });
    fixture.detectChanges();

    const cells = root().querySelector('tbody tr')!.textContent!;
    expect(cells).toContain('Fungicide');
    for (const text of ['8.000', '1600.00', '1200.00', '400.00', '25.00%']) {
      expect(cells).toContain(text);
    }
  });

  it('shows a loss in red and a missing margin as a dash', () => {
    http.expectOne(url).flush({ data: [{ ...row, profit: '-50.00', margin: null }] });
    fixture.detectChanges();

    expect(root().querySelector('td.negative')!.textContent).toContain('-50.00');
    expect(root().querySelector('tbody tr')!.textContent).toContain('—');
  });

  it('asks for the range typed', () => {
    http.expectOne(url).flush({ data: [] });
    fixture.detectChanges();

    const from = root().querySelector<HTMLInputElement>('#from')!;
    from.value = '2026-12-01';
    from.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    http.expectOne(`${url}?from=2026-12-01`).flush({ data: [row] });
  });

  it('offers the Excel and PDF files with the range that is showing', () => {
    http.expectOne(url).flush({ data: [] });
    fixture.detectChanges();
    const from = root().querySelector<HTMLInputElement>('#from')!;
    from.value = '2026-12-01';
    from.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    http.expectOne(`${url}?from=2026-12-01`).flush({ data: [] });
    fixture.detectChanges();

    const hrefs = Array.from(root().querySelectorAll('app-export-links a')).map((a) =>
      a.getAttribute('href'),
    );
    expect(hrefs).toEqual([
      `${url}?from=2026-12-01&format=xlsx`,
      `${url}?from=2026-12-01&format=pdf`,
    ]);
  });

  it('says so when the report cannot be loaded', () => {
    http.expectOne(url).flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });
});
