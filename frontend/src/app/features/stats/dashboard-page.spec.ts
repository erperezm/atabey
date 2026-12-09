import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { signal } from '@angular/core';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Dashboard, StatsCategory } from './dashboard-api';
import { DashboardPage } from './dashboard-page';

const answer = (category: StatsCategory, over: Partial<Dashboard> = {}): Dashboard => ({
  category,
  period: { from: '2026-12-01', to: '2026-12-09', days: 9 },
  previous: { from: '2026-11-22', to: '2026-11-30', days: 9 },
  indicators: [
    {
      key: 'revenue',
      format: 'money',
      higher_is_better: true,
      value: '12500.5',
      previous: '10000',
      change: '25.0',
    },
    {
      key: 'shrinkage',
      format: 'percent',
      higher_is_better: false,
      value: '4',
      previous: '2',
      change: '100.0',
    },
    {
      key: 'new',
      format: 'number',
      higher_is_better: null,
      value: '7',
      previous: '0',
      change: null,
    },
  ],
  ...over,
});

describe('DashboardPage', () => {
  let fixture: ComponentFixture<DashboardPage>;
  let http: HttpTestingController;
  const granted = signal<string[]>([]);
  const root = () => fixture.nativeElement as HTMLElement;
  const tab = (text: string) =>
    Array.from(root().querySelectorAll<HTMLButtonElement>('[role=tab]')).find((b) =>
      b.textContent?.includes(text),
    );

  beforeEach(() => {
    granted.set(['stats.sales.view', 'stats.purchases.view']);
    TestBed.configureTestingModule({
      imports: [DashboardPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        { provide: ProjectPermissions, useValue: { can: (p: string) => granted().includes(p) } },
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
  });

  /** Opens the page with what the user may see right now. */
  const create = () => {
    fixture = TestBed.createComponent(DashboardPage);
    fixture.detectChanges();
  };

  afterEach(() => http.verify());

  const first = (category: StatsCategory, over: Partial<Dashboard> = {}) => {
    create();
    TestBed.tick();
    http
      .expectOne('api/projects/4/dashboard?category=' + category + '&preset=this_month')
      .flush(answer(category, over));
    fixture.detectChanges();
  };

  it('has a tab for each category the user may see, and opens the first one for this month', () => {
    first('sales');

    expect(tab('Sales')).toBeDefined();
    expect(tab('Purchases')).toBeDefined();
    expect(tab('Finance')).toBeUndefined();
    expect(tab('Sales')!.getAttribute('aria-selected')).toBe('true');
  });

  it('shows each indicator with the previous value and the change, tone by what is good', () => {
    first('sales');
    const text = root().textContent!.replace(/\s+/g, ' ');

    expect(text).toContain('RD$ 12,500.50');
    expect(text).toContain('Before: RD$ 10,000.00 +25.0%');
    expect(text).toContain('4%');
    const changes = root().querySelectorAll('.change');
    expect(changes[0].classList).toContain('good');
    // More shrinkage is bad news.
    expect(changes[1].classList).toContain('bad');
    // Nothing to compare with: no change shown for the third one.
    expect(changes.length).toBe(2);
  });

  it('says which periods are compared', () => {
    first('sales');

    expect(root().textContent).toContain('2026-12-01');
    expect(root().textContent).toContain('2026-11-22');
  });

  it('reads the dashboard again for another tab', () => {
    first('sales');
    tab('Purchases')!.click();
    fixture.detectChanges();
    TestBed.tick();

    http
      .expectOne('api/projects/4/dashboard?category=purchases&preset=this_month')
      .flush(answer('purchases', { indicators: [] }));
    fixture.detectChanges();

    expect(root().textContent).toContain('no indicators');
  });

  it('reads the dashboard again for another period', () => {
    first('sales');
    const select = root().querySelector('#period') as HTMLSelectElement;
    select.value = 'last_30_days';
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    TestBed.tick();

    http
      .expectOne('api/projects/4/dashboard?category=sales&preset=last_30_days')
      .flush(answer('sales'));
  });

  it('asks for a custom period only once both days are chosen', () => {
    first('sales');
    const select = root().querySelector('#period') as HTMLSelectElement;
    select.value = 'custom';
    select.dispatchEvent(new Event('change'));
    fixture.detectChanges();
    TestBed.tick();
    http.expectNone((r) => r.url.includes('preset=custom'));

    (root().querySelector('#from') as HTMLInputElement).value = '2026-12-01';
    (root().querySelector('#from') as HTMLInputElement).dispatchEvent(new Event('input'));
    (root().querySelector('#to') as HTMLInputElement).value = '2026-12-05';
    (root().querySelector('#to') as HTMLInputElement).dispatchEvent(new Event('input'));
    Array.from(root().querySelectorAll('button'))
      .find((b) => b.textContent?.includes('Apply'))!
      .click();

    http
      .expectOne(
        'api/projects/4/dashboard?category=sales&preset=custom&from=2026-12-01&to=2026-12-05',
      )
      .flush(answer('sales'));
  });

  it('says so when the user may not see any statistics', () => {
    granted.set([]);
    create();
    TestBed.tick();

    expect(root().textContent).toContain('You cannot see any statistics');
  });
});
