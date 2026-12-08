import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, Router, convertToParamMap, provideRouter } from '@angular/router';
import { MessageService } from 'primeng/api';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { ExpenseFormPage } from './expense-form-page';
import { Expense } from './expenses-api';

const categories = [{ id: 1, name: 'Rent' }];
const suppliers = {
  data: [{ id: 7, name: 'Inmobiliaria SRL' }],
  meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 },
};

const existing: Expense = {
  id: 9,
  number: null,
  status: 'draft',
  expense_date: '2026-12-05',
  category: categories[0],
  description: 'December rent',
  supplier: { id: 7, name: 'Inmobiliaria SRL' },
  receipt_number: 'B01-1',
  type_606: '03',
  payment_terms: 'credit',
  due_date: '2027-01-04',
  currency: 'USD',
  exchange_rate: '58.500000',
  amount: '100.00',
  amount_dop: '5850.00',
  created_by: { id: 1, name: 'Ana' },
  confirmed_at: null,
  voided: null,
  editable: true,
};

describe('ExpenseFormPage', () => {
  let fixture: ComponentFixture<ExpenseFormPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const field = (id: string) => root().querySelector(`#${id}`) as HTMLInputElement;
  const type = (id: string, value: string) => {
    field(id).value = value;
    field(id).dispatchEvent(new Event('input'));
  };
  const choose = (id: string, value: string) => {
    const select = field(id) as unknown as HTMLSelectElement;
    select.value = [...select.options].find((o) => o.text.includes(value))!.value;
    select.dispatchEvent(new Event('change'));
  };
  const submit = () =>
    (root().querySelector('form') as HTMLFormElement).dispatchEvent(new Event('submit'));

  function open(expenseId: string | null, expense?: Expense, cats = categories) {
    TestBed.configureTestingModule({
      imports: [ExpenseFormPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: {
              paramMap: convertToParamMap(
                expenseId === null ? { id: '4' } : { id: '4', expenseId },
              ),
            },
          },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ExpenseFormPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/expense-categories').flush(cats);
    http.expectOne('api/projects/4/suppliers?status=active&per_page=100').flush(suppliers);
    if (expenseId !== null)
      http.expectOne(`api/projects/4/expenses/${expenseId}`).flush(expense ?? null);
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('creates a draft with what was typed and goes back to the list', () => {
    open(null);
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    type('date', '2026-12-05');
    choose('category', 'Rent');
    type('description', '  December rent ');
    type('amount', '15000');
    submit();

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/expenses' });
    expect(request.request.body).toEqual({
      expense_date: '2026-12-05',
      expense_category_id: 1,
      description: 'December rent',
      amount: 15000,
      currency: 'DOP',
      payment_terms: 'cash',
      supplier_id: null,
      receipt_number: null,
      type_606: null,
    });
    request.flush({ ...existing, id: 10 });
    expect(navigate).toHaveBeenCalledWith(['/projects', 4, 'expenses']);
  });

  it('does not send a form without a category, a description or an amount', () => {
    open(null);
    submit();

    http.expectNone('api/projects/4/expenses');
  });

  it('sends the supplier, receipt, dollars and credit as chosen', () => {
    open(null);
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    choose('category', 'Rent');
    type('description', 'Rent');
    type('amount', '100.5');
    choose('currency', 'USD');
    choose('terms', 'On credit');
    choose('supplier', 'Inmobiliaria');
    type('receipt', ' B01-1 ');
    choose('type606', 'Leases');
    submit();

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/expenses' });
    expect(request.request.body).toMatchObject({
      amount: 100.5,
      currency: 'USD',
      payment_terms: 'credit',
      supplier_id: 7,
      receipt_number: 'B01-1',
      type_606: '03',
    });
    request.flush(existing);
  });

  it('loads a draft to edit, shows its rate and due date, and updates it', () => {
    open('9', existing);
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    expect(field('description').value).toBe('December rent');
    expect(field('amount').value).toBe('100');
    expect(root().textContent).toContain('RD$ 5850.00 at rate 58.500000');
    expect(root().textContent).toContain('due 2027-01-04');

    type('description', 'Rent for December');
    submit();
    const request = http.expectOne({ method: 'PATCH', url: 'api/projects/4/expenses/9' });
    expect(request.request.body).toMatchObject({ description: 'Rent for December' });
    request.flush(existing);
  });

  it('shows a confirmed expense read-only', () => {
    open('9', { ...existing, status: 'confirmed', number: 'EXP-000001', editable: false });

    expect(root().textContent).toContain('EXP-000001');
    expect(root().textContent).toContain('can no longer be changed');
    expect(field('description').disabled).toBe(true);
    expect(root().querySelector('p-button')).toBeNull();
  });

  it('asks to add a category first when the project has none', () => {
    open(null, undefined, []);

    expect(root().textContent).toContain('Add at least one expense category first.');
  });

  it('shows the reason the server gives next to the field', () => {
    open(null);
    choose('category', 'Rent');
    type('description', 'Rent');
    type('amount', '10');
    choose('currency', 'USD');
    submit();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/expenses' })
      .flush(
        { errors: { exchange_rate: ["Today's rate is missing."] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();

    expect(root().textContent).toContain("Today's rate is missing.");
  });

  it('says so when the expense cannot be loaded', () => {
    TestBed.configureTestingModule({
      imports: [ExpenseFormPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4', expenseId: '9' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ExpenseFormPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/expense-categories').flush(categories);
    http.expectOne('api/projects/4/suppliers?status=active&per_page=100').flush(suppliers);
    http
      .expectOne('api/projects/4/expenses/9')
      .flush(null, { status: 404, statusText: 'Not Found' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('could not be loaded');
  });

  it('voids a confirmed expense with a reason when allowed', () => {
    TestBed.configureTestingModule({
      imports: [ExpenseFormPage, translocoTesting],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        MessageService,
        { provide: ProjectPermissions, useValue: { can: (p: string) => p === 'expenses.void' } },
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ id: '4', expenseId: '9' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(ExpenseFormPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/expense-categories').flush(categories);
    http.expectOne('api/projects/4/suppliers?status=active&per_page=100').flush(suppliers);
    const confirmed: Expense = {
      ...existing,
      status: 'confirmed',
      number: 'EXP-000001',
      editable: false,
    };
    http.expectOne('api/projects/4/expenses/9').flush(confirmed);
    fixture.detectChanges();

    [...root().querySelectorAll('button')].find((b) => b.textContent?.trim() === 'Void')!.click();
    fixture.detectChanges();
    const input = root().querySelector(
      'input[placeholder="Reason for voiding"]',
    ) as HTMLInputElement;
    input.value = 'Paid twice';
    input.dispatchEvent(new Event('input'));
    [...root().querySelectorAll('button')]
      .find((b) => b.textContent?.trim() === 'Confirm void')!
      .click();

    const request = http.expectOne({ method: 'POST', url: 'api/projects/4/expenses/9/void' });
    expect(request.request.body).toEqual({ reason: 'Paid twice' });
    request.flush({
      ...confirmed,
      status: 'voided',
      voided: { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Paid twice' },
    });
    fixture.detectChanges();

    expect(root().textContent).toContain('Voided: Paid twice');
  });
});
