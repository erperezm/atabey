import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Expense } from './expenses-api';
import { ExpensesPage } from './expenses-page';

const expense = (id: number, overrides: Partial<Expense> = {}): Expense => ({
  id,
  number: null,
  status: 'draft',
  expense_date: '2026-12-05',
  category: { id: 1, name: 'Rent' },
  description: `Expense ${id}`,
  supplier: null,
  receipt_number: null,
  type_606: null,
  payment_terms: 'cash',
  due_date: null,
  currency: 'DOP',
  exchange_rate: '1.000000',
  amount: '15000.00',
  amount_dop: '15000.00',
  created_by: { id: 1, name: 'Ana' },
  confirmed_at: null,
  voided: null,
  editable: true,
  ...overrides,
});

describe('ExpensesPage', () => {
  let fixture: ComponentFixture<ExpensesPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));
  const listUrl = (query = 'page=1') => `api/projects/4/expenses?${query}`;
  const page = (list: Expense[], current = 1, last = 1) => ({
    data: list,
    meta: { current_page: current, last_page: last, per_page: 25, total: list.length },
  });

  function open(
    allowed: string[],
    list = [expense(1), expense(2, { status: 'confirmed', number: 'EXP-000001', editable: false })],
  ) {
    TestBed.configureTestingModule({
      imports: [ExpensesPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4' }) } },
        },
        { provide: ProjectPermissions, useValue: { can: (p: string) => allowed.includes(p) } },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ExpensesPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/expense-categories').flush([{ id: 1, name: 'Rent' }]);
    http.expectOne(listUrl()).flush(page(list));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the expenses with their status and the number of a confirmed one', () => {
    open(['expenses.view']);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].textContent).toContain('Expense 1');
    expect(rows[0].textContent).toContain('Draft');
    expect(rows[0].textContent).toContain('DOP 15000.00');
    expect(rows[1].textContent).toContain('EXP-000001');
    expect(rows[1].textContent).toContain('Confirmed');
  });

  it('shows the amount in pesos of a dollar expense and marks the ones on credit', () => {
    open(
      ['expenses.view'],
      [
        expense(1, {
          currency: 'USD',
          amount: '100.00',
          amount_dop: '5850.00',
          payment_terms: 'credit',
        }),
      ],
    );

    const row = root().querySelector('tbody tr')!;
    expect(row.textContent).toContain('USD 100.00');
    expect(row.textContent).toContain('RD$ 5850.00');
    expect(row.textContent).toContain('On credit');
  });

  it('offers edit, confirm and delete only for what the person may change', () => {
    open(['expenses.view', 'expenses.delete']);

    const [draft, confirmed] = [...root().querySelectorAll('tbody tr')];
    expect(draft.querySelector('a[aria-label="Edit Expense 1"]')).not.toBeNull();
    expect(draft.querySelector('button[aria-label="Confirm Expense 1"]')).not.toBeNull();
    expect(draft.querySelector('button[aria-label="Delete Expense 1"]')).not.toBeNull();
    expect(confirmed.querySelector('a[aria-label="View Expense 2"]')).not.toBeNull();
    expect(confirmed.querySelector('button')).toBeNull();
  });

  it('does not offer to delete to someone without that permission', () => {
    open(['expenses.view']);

    expect(root().querySelector('button[aria-label^="Delete"]')).toBeNull();
    expect(root().textContent).not.toContain('Add expense');
  });

  it('confirms a draft and reloads the page', () => {
    open(['expenses.view']);
    (root().querySelector('button[aria-label="Confirm Expense 1"]') as HTMLButtonElement).click();

    http
      .expectOne({ method: 'POST', url: 'api/projects/4/expenses/1/confirm' })
      .flush(expense(1, { status: 'confirmed', number: 'EXP-000001', editable: false }));
    http
      .expectOne(listUrl())
      .flush(page([expense(1, { status: 'confirmed', number: 'EXP-000001', editable: false })]));
    fixture.detectChanges();
    expect(root().textContent).toContain('EXP-000001');
  });

  it('shows the reason when the server refuses to confirm', () => {
    open(['expenses.view']);
    (root().querySelector('button[aria-label="Confirm Expense 1"]') as HTMLButtonElement).click();

    http
      .expectOne({ method: 'POST', url: 'api/projects/4/expenses/1/confirm' })
      .flush(
        { errors: { exchange_rate: ["Today's rate is missing."] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();
    expect(root().querySelector('[role="alert"]')?.textContent).toContain('rate is missing');
  });

  it('asks to confirm before deleting, then reloads', () => {
    open(['expenses.view', 'expenses.delete']);
    (root().querySelector('button[aria-label="Delete Expense 1"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    button('Confirm delete')!.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/expenses/1' }).flush(null, {
      status: 204,
      statusText: 'No Content',
    });
    http.expectOne(listUrl()).flush(page([expense(2, { status: 'confirmed', editable: false })]));
    fixture.detectChanges();
    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('searches from the first page with what was typed and the dates chosen', () => {
    open(['expenses.view']);
    const q = root().querySelector('#q') as HTMLInputElement;
    q.value = 'rent';
    q.dispatchEvent(new Event('input'));
    const from = root().querySelector('#from') as HTMLInputElement;
    from.value = '2026-12-01';
    from.dispatchEvent(new Event('input'));
    button('Search')!.click();

    http.expectOne(listUrl('q=rent&from=2026-12-01&page=1')).flush(page([expense(1)]));
    fixture.detectChanges();
    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('tells apart an empty project from a search without results', () => {
    open(['expenses.view'], []);
    expect(root().textContent).toContain('There are no expenses yet.');

    const q = root().querySelector('#q') as HTMLInputElement;
    q.value = 'zzz';
    q.dispatchEvent(new Event('input'));
    button('Search')!.click();
    http.expectOne(listUrl('q=zzz&page=1')).flush(page([]));
    fixture.detectChanges();
    expect(root().textContent).toContain('No expense matches the search.');
  });

  it('offers to delete a voided expense, after asking to confirm', () => {
    open(['expenses.view', 'expenses.delete'], [expense(7, { status: 'voided', editable: false })]);

    (root().querySelector('button[aria-label="Delete Expense 7"]') as HTMLButtonElement).click();
    fixture.detectChanges();
    button('Confirm delete')!.click();

    http
      .expectOne({ method: 'DELETE', url: 'api/projects/4/expenses/7' })
      .flush(null, { status: 204, statusText: 'No Content' });
    http.expectOne(listUrl()).flush(page([]));
  });
});
