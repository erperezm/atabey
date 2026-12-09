import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectsComparisonPage } from './projects-comparison-page';
import { ProjectComparison } from './reports-api';

const row: ProjectComparison = {
  project: { id: 4, name: 'Cibao' },
  sales: '1000.00',
  cost: '750.00',
  profit: '250.00',
  margin: '25.00',
  inventory_value: '2250.00',
  receivable: '300.00',
  payable: '120.00',
};

describe('ProjectsComparisonPage', () => {
  let fixture: ComponentFixture<ProjectsComparisonPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const url = 'api/reports/projects-comparison';

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [ProjectsComparisonPage, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ProjectsComparisonPage);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows sales, profit, stock and debts of each project', () => {
    http.expectOne(url).flush({ data: [row] });
    fixture.detectChanges();

    const cells = root().querySelector('tbody tr')!.textContent!;
    expect(cells).toContain('Cibao');
    for (const text of ['1000.00', '750.00', '250.00', '25.00%', '2250.00', '300.00', '120.00']) {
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

  it('says so when the report cannot be loaded', () => {
    http.expectOne(url).flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });
});
