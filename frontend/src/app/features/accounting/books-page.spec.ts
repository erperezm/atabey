import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { Account } from './accounts-api';
import {
  BalanceSheet,
  BookAccount,
  IncomeStatement,
  JournalPage,
  Ledger,
  TrialBalance,
} from './books-api';
import { BooksPage } from './books-page';

const cash: BookAccount = {
  id: 1,
  code: '1101',
  name: 'Efectivo en caja',
  name_en: 'Cash on hand',
};
const rent: BookAccount = { id: 2, code: '6101', name: 'Alquiler', name_en: 'Rent' };
const account = (a: BookAccount): Account => ({
  ...a,
  type: 'asset',
  parent_id: null,
  is_system: true,
  active: true,
});
const journal: JournalPage = {
  total: 1,
  page: 1,
  per_page: 50,
  data: [
    {
      id: 5,
      entry_date: '2026-12-05',
      description: 'Rent',
      source_type: 'manual',
      is_reversal: false,
      lines: [
        { account: rent, debit: '300.00', credit: '0.00' },
        { account: cash, debit: '0.00', credit: '300.00' },
      ],
    },
  ],
};
const ledger: Ledger = {
  account: cash,
  opening: '1000.00',
  rows: [
    {
      entry_id: 5,
      entry_date: '2026-12-05',
      description: 'Rent',
      debit: '0.00',
      credit: '300.00',
      balance: '700.00',
    },
  ],
  debit: '0.00',
  credit: '300.00',
  closing: '700.00',
};
const trial: TrialBalance = {
  rows: [
    {
      account: cash,
      opening: '0.00',
      debit: '1000.00',
      credit: '300.00',
      debit_balance: '700.00',
      credit_balance: '0.00',
    },
  ],
  totals: { debit: '1000.00', credit: '300.00', debit_balance: '700.00', credit_balance: '0.00' },
  balanced: false,
};

const income: IncomeStatement = {
  sections: {
    income: [
      {
        account: { id: 3, code: '4101', name: 'Ventas gravadas', name_en: 'Taxable sales' },
        amount: '400.00',
      },
    ],
    cost: [],
    expense: [{ account: rent, amount: '100.00' }],
  },
  totals: {
    income: '400.00',
    cost: '0.00',
    gross_profit: '400.00',
    expense: '100.00',
    net_profit: '300.00',
  },
};
const sheet: BalanceSheet = {
  as_of: '2026-12-31',
  sections: { asset: [{ account: cash, amount: '700.00' }], liability: [], equity: [] },
  totals: {
    assets: '700.00',
    liabilities: '0.00',
    equity: '600.00',
    result: '600.00',
    liabilities_equity: '600.00',
  },
  balanced: false,
};

describe('BooksPage', () => {
  let fixture: ComponentFixture<BooksPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const base = 'api/projects/4';
  const tab = (name: string) =>
    [...root().querySelectorAll<HTMLButtonElement>('[role=tab]')].find((b) =>
      b.textContent?.includes(name),
    )!;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [BooksPage, translocoTesting],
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
    fixture = TestBed.createComponent(BooksPage);
    fixture.detectChanges();
    http.expectOne(`${base}/accounts`).flush([account(cash), account(rent)]);
    http.expectOne(`${base}/books/journal?page=1`).flush(journal);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('shows the journal with its lines and offers the downloads', () => {
    expect(root().querySelector('.entry')!.textContent).toContain('Rent');
    expect(root().querySelector('.entry')!.textContent).toContain('300.00');
    const hrefs = [...root().querySelectorAll('app-export-links a')].map((a) =>
      a.getAttribute('href'),
    );
    expect(hrefs[0]).toBe(`${base}/books/journal?format=xlsx`);
  });

  it('shows the ledger of the account picked with its running balance', () => {
    tab('Ledger').click();
    fixture.detectChanges();
    expect(root().textContent).toContain('Pick an account');

    const select = root().querySelector<HTMLSelectElement>('#account')!;
    select.value = '1';
    select.dispatchEvent(new Event('change'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    http.expectOne(`${base}/books/ledger?account_id=1`).flush(ledger);
    fixture.detectChanges();

    expect(root().querySelector('.opening')!.textContent).toContain('1000.00');
    expect(root().querySelector('tbody tr:nth-child(2)')!.textContent).toContain('700.00');
    expect(root().querySelector('.closing')!.textContent).toContain('700.00');
    expect(root().querySelector('app-export-links a')!.getAttribute('href')).toContain(
      'account_id=1',
    );
  });

  it('shows the trial balance and warns when it does not balance', () => {
    tab('Trial balance').click();
    http.expectOne(`${base}/books/trial-balance`).flush(trial);
    fixture.detectChanges();

    expect(root().querySelector('tfoot')!.textContent).toContain('1000.00');
    expect(root().querySelector('.balance-check')!.classList).toContain('unbalanced');
  });

  it('asks for the range typed', () => {
    const from = root().querySelector<HTMLInputElement>('#from')!;
    from.value = '2026-12-01';
    from.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    http.expectOne(`${base}/books/journal?from=2026-12-01&page=1`).flush(journal);
  });

  it('says so when the books cannot be loaded', () => {
    tab('Trial balance').click();
    http
      .expectOne(`${base}/books/trial-balance`)
      .flush({}, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')).not.toBeNull();
  });

  it('shows the income statement down to the net profit', () => {
    tab('Income statement').click();
    http.expectOne(`${base}/books/income-statement`).flush(income);
    fixture.detectChanges();

    const text = root().querySelector('.statement')!.textContent!;
    expect(text).toContain('Taxable sales');
    expect(text).toContain('Gross profit');
    expect(root().querySelector('.closing')!.textContent).toContain('300.00');
  });

  it('shows the balance sheet as of one date, with no start date, and warns when it does not match', () => {
    tab('Balance sheet').click();
    fixture.detectChanges();
    expect(root().querySelector('#from')).toBeNull();

    const to = root().querySelector<HTMLInputElement>('#to')!;
    to.value = '2026-12-31';
    to.dispatchEvent(new Event('input'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    http.match(`${base}/books/balance-sheet`).forEach((r) => r.flush(sheet));
    http.expectOne(`${base}/books/balance-sheet?to=2026-12-31`).flush(sheet);
    fixture.detectChanges();

    expect(root().querySelector('.statement')!.textContent).toContain('700.00');
    expect(root().querySelector('.balance-check')!.classList).toContain('unbalanced');
  });

  it('shows the reconciliations and flags a difference', () => {
    tab('Reconciliations').click();
    http.expectOne(`${base}/books/reconciliations`).flush({
      as_of: '2026-12-09',
      matches: false,
      rows: [
        {
          control: 'receivable',
          subledger: '436.00',
          books: '436.00',
          difference: '0.00',
          matches: true,
        },
        {
          control: 'payable',
          subledger: '0.00',
          books: '50.00',
          difference: '50.00',
          matches: false,
        },
      ],
    });
    fixture.detectChanges();

    expect(root().querySelectorAll('tbody tr.unbalanced').length).toBe(1);
    expect(root().querySelector('.balance-check')!.classList).toContain('unbalanced');
    expect(root().querySelector('form.filters')).toBeNull();
  });
});
