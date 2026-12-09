import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Account } from './accounts-api';
import { ManualEntry } from './journal-api';
import { JournalEntriesPage } from './journal-entries-page';

const account = (id: number, code: string, name: string, active = true): Account => ({
  id,
  code,
  name,
  name_en: null,
  type: 'asset',
  parent_id: null,
  is_system: true,
  active,
});
const accounts = [
  account(1, '1101', 'Efectivo en caja'),
  account(2, '6101', 'Sueldos'),
  account(3, '6199', 'Apagada', false),
];
const entry: ManualEntry = {
  id: 7,
  entry_date: '2026-12-05',
  description: 'December salaries',
  reversed: false,
  lines: [
    { account: { id: 2, code: '6101', name: 'Sueldos' }, debit: '25000.00', credit: '0.00' },
    {
      account: { id: 1, code: '1101', name: 'Efectivo en caja' },
      debit: '0.00',
      credit: '25000.00',
    },
  ],
};

describe('JournalEntriesPage', () => {
  let fixture: ComponentFixture<JournalEntriesPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const base = 'api/projects/4';

  function set(selector: string, value: string, event = 'input') {
    const el = root().querySelector<HTMLInputElement | HTMLSelectElement>(selector)!;
    el.value = value;
    el.dispatchEvent(new Event(event));
  }
  const row = (i: number) => root().querySelectorAll('.lines tbody tr')[i];
  function fillLine(i: number, accountId: string, debit: string, credit: string) {
    const r = row(i);
    const select = r.querySelector('select')!;
    select.value = accountId;
    select.dispatchEvent(new Event('change'));
    const [d, c] = Array.from(r.querySelectorAll('input'));
    d.value = debit;
    d.dispatchEvent(new Event('input'));
    c.value = credit;
    c.dispatchEvent(new Event('input'));
  }

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [JournalEntriesPage, translocoTesting],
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
    fixture = TestBed.createComponent(JournalEntriesPage);
    fixture.detectChanges();
    http.expectOne(`${base}/accounts`).flush(accounts);
    http.expectOne(`${base}/journal-entries`).flush({ data: [entry] });
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('lists the entries and offers only the active accounts', () => {
    expect(root().querySelector('.entry')!.textContent).toContain('December salaries');
    const options = Array.from(row(0).querySelectorAll('option')).map((o) => o.textContent);
    expect(options.join()).toContain('Sueldos');
    expect(options.join()).not.toContain('Apagada');
  });

  it('shows whether debits and credits match and only posts a balanced entry', () => {
    set('#description', 'Salaries');
    fillLine(0, '2', '100', '');
    fillLine(1, '1', '', '90');
    fixture.detectChanges();

    expect(root().querySelector('tfoot tr')!.classList).toContain('unbalanced');
    expect(root().querySelector<HTMLButtonElement>('button[type=submit]')!.disabled).toBe(true);

    fillLine(1, '1', '', '100');
    fixture.detectChanges();
    expect(root().querySelector('.total-debit')!.textContent).toBe('100.00');
    expect(root().querySelector('tfoot tr')!.classList).toContain('balanced');
    expect(root().querySelector<HTMLButtonElement>('button[type=submit]')!.disabled).toBe(false);

    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    const post = http.expectOne(`${base}/journal-entries`);
    expect(post.request.body.lines).toEqual([
      { account_id: 2, debit: '100', credit: undefined },
      { account_id: 1, debit: undefined, credit: '100' },
    ]);
    post.flush(entry, { status: 201, statusText: 'Created' });
    http.expectOne(`${base}/journal-entries`).flush({ data: [entry] });
  });

  it('shows what the server objected to', () => {
    set('#description', 'Salaries');
    fillLine(0, '2', '100', '');
    fillLine(1, '1', '', '100');
    fixture.detectChanges();
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    http
      .expectOne(`${base}/journal-entries`)
      .flush(
        { errors: { lines: ['The entry does not balance'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')!.textContent).toContain('does not balance');
  });

  it('undoes an entry', () => {
    const undo = root().querySelector<HTMLButtonElement>('.entry button')!;
    undo.click();

    http.expectOne(`${base}/journal-entries/7/reverse`).flush({ ...entry, reversed: true });
    http.expectOne(`${base}/journal-entries`).flush({ data: [{ ...entry, reversed: true }] });
    fixture.detectChanges();

    expect(root().querySelector('.entry.reversed')).not.toBeNull();
    expect(root().querySelector('.entry button')).toBeNull();
  });

  it('keeps at least two lines', () => {
    expect(root().querySelectorAll('.lines tbody tr').length).toBe(2);
    root().querySelector<HTMLButtonElement>('.lines .actions button')!.click();
    fixture.detectChanges();
    expect(root().querySelectorAll('.lines tbody tr').length).toBe(2);
  });
});
