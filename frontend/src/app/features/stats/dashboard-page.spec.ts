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
      has_detail: true,
      alert: false,
      value: '12500.5',
      previous: '10000',
      change: '25.0',
    },
    {
      key: 'shrinkage',
      format: 'percent',
      higher_is_better: false,
      has_detail: false,
      alert: false,
      value: '4',
      previous: '2',
      change: '100.0',
    },
    {
      key: 'new',
      format: 'number',
      higher_is_better: null,
      has_detail: false,
      alert: false,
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

  describe('alerts', () => {
    it('shows an indicator in alert in red with what to do', () => {
      first('sales', {
        indicators: [
          { ...answer('sales').indicators[0], key: 'net_profit', alert: true },
          { ...answer('sales').indicators[1], key: 'revenue' },
        ],
      });

      const cards = root().querySelectorAll('.card');
      expect(cards[0].classList).toContain('alert');
      expect(cards[0].textContent).toContain('The period closed with a loss');
      expect(cards[1].classList).not.toContain('alert');
      expect(root().querySelectorAll('.alert-text').length).toBe(1);
    });
  });

  describe('details', () => {
    const detail = {
      key: 'revenue',
      period: { from: '2026-12-01', to: '2026-12-09', days: 9 },
      columns: [
        { key: 'product', format: 'text' },
        { key: 'margin', format: 'percent' },
        { key: 'net', format: 'money' },
        { key: 'last_sale', format: 'date' },
        { key: 'suspend', format: 'yesno' },
      ],
      rows: [
        { product: 'Fungicide', margin: '20.00', net: '1000', last_sale: null, suspend: 'yes' },
      ],
    };

    it('offers the rows only where an indicator has them', () => {
      first('sales');

      expect(root().querySelectorAll('.card .link').length).toBe(1);
    });

    it('opens the rows behind an indicator as a table, and closes them again', () => {
      first('sales');
      root().querySelector<HTMLButtonElement>('.card .link')!.click();
      fixture.detectChanges();
      http.expectOne('api/projects/4/dashboard/sales/revenue?preset=this_month').flush(detail);
      fixture.detectChanges();

      const text = root().querySelector('.detail')!.textContent!.replace(/\s+/g, ' ');
      expect(text).toContain('Fungicide');
      expect(text).toContain('20%');
      expect(text).toContain('RD$ 1,000.00');
      expect(text).toContain('–');
      expect(text).toContain('Yes');

      root().querySelector<HTMLButtonElement>('.card .link')!.click();
      fixture.detectChanges();
      expect(root().querySelector('.detail')).toBeNull();
    });

    it('says so when there is nothing to list, or the rows cannot be loaded', () => {
      first('sales');
      const open = () => root().querySelector<HTMLButtonElement>('.card .link')!.click();
      open();
      fixture.detectChanges();
      http
        .expectOne('api/projects/4/dashboard/sales/revenue?preset=this_month')
        .flush({ ...detail, rows: [] });
      fixture.detectChanges();
      expect(root().querySelector('.detail')!.textContent).toContain('Nothing to show');

      open(); // Close.
      open(); // Open again: now it fails.
      fixture.detectChanges();
      http
        .expectOne('api/projects/4/dashboard/sales/revenue?preset=this_month')
        .flush('no', { status: 500, statusText: 'Server Error' });
      fixture.detectChanges();
      expect(root().querySelector('.detail [role=alert]')).not.toBeNull();
    });
  });
});
