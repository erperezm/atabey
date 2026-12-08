import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { AuditEntry, AuditOptions, AuditPage, changedFields } from './audit-log-api';
import { AuditLogPage } from './audit-log-page';

const entry = (over: Partial<AuditEntry> = {}): AuditEntry => ({
  id: 1,
  date: '2026-12-08T10:00:00-04:00',
  user: { id: 2, name: 'Bea' },
  module: 'exchange_rates',
  action: 'updated',
  description: 'updated',
  subject: { type: 'daily_rate', id: 3 },
  old: { dop_per_usd: '58.000000' },
  new: { dop_per_usd: '60.000000' },
  properties: {},
  ...over,
});

const page = (data: AuditEntry[], current = 1, last = 1): AuditPage => ({
  data,
  meta: { current_page: current, last_page: last, per_page: 25, total: data.length },
});

const options: AuditOptions = {
  users: [{ id: 2, name: 'Bea' }],
  modules: ['exchange_rates', 'members'],
  actions: ['created', 'updated'],
};

describe('changedFields', () => {
  it('lists each changed field with its value before and after', () => {
    expect(changedFields(entry())).toEqual([
      { field: 'dop_per_usd', before: '58.000000', after: '60.000000' },
    ]);
  });

  it('shows a dash for a value that did not exist', () => {
    expect(changedFields(entry({ old: {}, new: { name: 'Cibao' } }))).toEqual([
      { field: 'name', before: '—', after: 'Cibao' },
    ]);
  });
});

describe('AuditLogPage', () => {
  let fixture: ComponentFixture<AuditLogPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;

  function open(first: AuditPage = page([entry()])) {
    TestBed.configureTestingModule({
      imports: [AuditLogPage, translocoTesting],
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
    fixture = TestBed.createComponent(AuditLogPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/audit-log/options').flush(options);
    http.expectOne((req) => req.url === 'api/projects/4/audit-log').flush(first);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the entries with who, what and the values before and after', () => {
    open();

    const text = root().textContent ?? '';
    expect(text).toContain('Bea');
    expect(text).toContain('updated');
    expect(text).toContain('58.000000');
    expect(text).toContain('60.000000');
  });

  it('offers the people, modules and actions of the log as filters', () => {
    open();

    const modules = [...root().querySelectorAll('#audit-module option')].map((o) => o.textContent);
    expect(modules.join(' ')).toContain('members');
    expect(root().querySelectorAll('#audit-user option').length).toBe(2);
  });

  it('sends the chosen filters and goes back to the first page', () => {
    open();

    const module = root().querySelector('#audit-module') as HTMLSelectElement;
    module.value = 'members';
    module.dispatchEvent(new Event('change'));
    const from = root().querySelector('#audit-from') as HTMLInputElement;
    from.value = '2026-12-01';
    from.dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne((r) => r.url === 'api/projects/4/audit-log');
    expect(req.request.params.get('module')).toBe('members');
    expect(req.request.params.get('from')).toBe('2026-12-01');
    expect(req.request.params.get('page')).toBe('1');
    expect(req.request.params.has('user')).toBe(false);
    req.flush(page([]));
    fixture.detectChanges();

    expect(root().textContent).toContain('Nothing matches');
  });

  it('moves between pages', () => {
    open(page([entry()], 1, 3));

    const next = [...root().querySelectorAll('.pager button')].find((b) =>
      b.textContent?.includes('Next'),
    ) as HTMLButtonElement;
    next.click();

    const req = http.expectOne((r) => r.url === 'api/projects/4/audit-log');
    expect(req.request.params.get('page')).toBe('2');
    req.flush(page([entry({ id: 2 })], 2, 3));
  });

  it('disables going back on the first page', () => {
    open(page([entry()], 1, 3));

    const previous = [...root().querySelectorAll('.pager button')].find((b) =>
      b.textContent?.includes('Previous'),
    ) as HTMLButtonElement;
    expect(previous.disabled).toBe(true);
  });

  it('says so when the log cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [AuditLogPage, translocoTesting],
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
    fixture = TestBed.createComponent(AuditLogPage);
    fixture.detectChanges();
    http
      .expectOne('api/projects/4/audit-log/options')
      .flush('x', { status: 403, statusText: 'No' });
    http
      .expectOne((r) => r.url === 'api/projects/4/audit-log')
      .flush('x', { status: 403, statusText: 'No' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')).not.toBeNull();
  });
});
