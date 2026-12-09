import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { RecurringExpensesPage } from './recurring-expenses-page';
import { RecurringExpense } from './recurring-expenses-api';

const rent: RecurringExpense = {
  id: 7,
  category: { id: 1, name: 'Rent' },
  description: 'Office rent',
  supplier: null,
  type_606: null,
  payment_terms: 'cash',
  currency: 'DOP',
  amount: '25000.00',
  day_of_month: 1,
  active: true,
  last_generated_month: '2026-12',
};

describe('RecurringExpensesPage', () => {
  let fixture: ComponentFixture<RecurringExpensesPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const base = 'api/projects/4';

  const type = (selector: string, value: string) => {
    const input = root().querySelector<HTMLInputElement>(selector)!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
    input.dispatchEvent(new Event('change'));
  };
  const button = (text: string) =>
    [...root().querySelectorAll<HTMLButtonElement>('button')].find((b) =>
      b.textContent?.includes(text),
    )!;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [RecurringExpensesPage, translocoTesting],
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
    fixture = TestBed.createComponent(RecurringExpensesPage);
    fixture.detectChanges();
    http.expectOne(`${base}/expense-categories`).flush([{ id: 1, name: 'Rent', account_id: null }]);
    http.expectOne((r) => r.url === `${base}/suppliers`).flush({ data: [], meta: {} });
    http.expectOne(`${base}/recurring-expenses`).flush({ data: [rent] });
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  it('lists the monthly expenses with their day and last draft', () => {
    const row = root().querySelector('tbody tr')!.textContent!;
    expect(row).toContain('Office rent');
    expect(row).toContain('25000.00');
    expect(row).toContain('2026-12');
  });

  it('creates one with the typed data', () => {
    type('#description', 'Internet');
    type('#amount', '1500');
    type('#day', '5');
    const category = root().querySelector<HTMLSelectElement>('#category')!;
    category.selectedIndex = 1;
    category.dispatchEvent(new Event('change'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));

    const req = http.expectOne(`${base}/recurring-expenses`);
    expect(req.request.method).toBe('POST');
    expect(req.request.body).toMatchObject({
      description: 'Internet',
      amount: 1500,
      day_of_month: 5,
      expense_category_id: 1,
      supplier_id: null,
      active: true,
    });
    req.flush({ ...rent, id: 8 });
    http.expectOne(`${base}/recurring-expenses`).flush({ data: [rent] });
  });

  it('switches one off', () => {
    button('Switch off').click();
    const req = http.expectOne(`${base}/recurring-expenses/7`);
    expect(req.request.method).toBe('PATCH');
    expect(req.request.body.active).toBe(false);
    req.flush({ ...rent, active: false });
    http.expectOne(`${base}/recurring-expenses`).flush({ data: [{ ...rent, active: false }] });
    fixture.detectChanges();
    expect(root().querySelector('tbody tr')!.classList).toContain('off');
  });

  it('loads one into the form to change it and deletes it', () => {
    button('Edit').click();
    fixture.detectChanges();
    expect(root().querySelector<HTMLInputElement>('#description')!.value).toBe('Office rent');

    button('Delete').click();
    const req = http.expectOne(`${base}/recurring-expenses/7`);
    expect(req.request.method).toBe('DELETE');
    req.flush(null);
    http.expectOne(`${base}/recurring-expenses`).flush({ data: [] });
    fixture.detectChanges();
    expect(root().textContent).toContain('no monthly expenses');
  });

  it('shows the reason when the server refuses', () => {
    type('#description', 'x');
    type('#amount', '10');
    const category = root().querySelector<HTMLSelectElement>('#category')!;
    category.selectedIndex = 1;
    category.dispatchEvent(new Event('change'));
    root().querySelector('form')!.dispatchEvent(new Event('submit'));
    http
      .expectOne(`${base}/recurring-expenses`)
      .flush(
        { errors: { day_of_month: ['Too far.'] } },
        { status: 422, statusText: 'Unprocessable' },
      );
    fixture.detectChanges();
    expect(root().querySelector('[role=alert]')!.textContent).toContain('Too far.');
  });
});
