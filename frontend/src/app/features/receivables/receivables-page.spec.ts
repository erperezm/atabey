import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { Receivable } from './receivables-api';
import { ReceivablesPage } from './receivables-page';

const receivable = (id: number, overrides: Partial<Receivable> = {}): Receivable => ({
  id,
  invoice: `INV-00000${id}`,
  customer: { id: 1, name: 'Ana Perez' },
  issued_on: '2026-12-05',
  due_date: '2027-01-04',
  total: '3010.00',
  amount_paid: '0.00',
  balance: '3010.00',
  status: 'open',
  overdue: false,
  days_overdue: 0,
  ...overrides,
});

describe('ReceivablesPage', () => {
  let fixture: ComponentFixture<ReceivablesPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));
  const listUrl = (query = 'page=1') => `api/projects/4/receivables?${query}`;
  const page = (list: Receivable[]) => ({
    data: list,
    meta: { current_page: 1, last_page: 1, per_page: 25, total: list.length },
  });

  function open(
    allowed: string[],
    list = [receivable(1), receivable(2, { overdue: true, days_overdue: 9 })],
  ) {
    TestBed.configureTestingModule({
      imports: [ReceivablesPage, translocoTesting],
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
    fixture = TestBed.createComponent(ReceivablesPage);
    fixture.detectChanges();
    http.expectOne(listUrl()).flush(page(list));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the debts with the document, amount, balance and the days overdue', () => {
    open(['receivables.view']);

    const rows = root().querySelectorAll('tbody tr');
    expect(rows.length).toBe(2);
    expect(rows[0].textContent).toContain('Ana Perez');
    expect(rows[0].textContent).toContain('INV-000001');
    expect(rows[0].textContent).toContain('RD$ 3010.00');
    expect(rows[1].textContent).toContain('9 days overdue');
  });

  it('shows a message when nothing is owed', () => {
    open(['receivables.view'], []);

    expect(root().textContent).toContain('Nobody owes anything yet');
  });

  it('asks only for what is owed and overdue when that is ticked', () => {
    open(['receivables.view']);

    const box = root().querySelector<HTMLInputElement>('input[type=checkbox]')!;
    box.click();
    http.expectOne(listUrl('overdue=1&page=1')).flush(page([receivable(2)]));
    fixture.detectChanges();

    expect(root().querySelectorAll('tbody tr').length).toBe(1);
  });

  it('offers to change the due date only to who may correct', () => {
    open(['receivables.view']);

    expect(button('Change due date')).toBeUndefined();
  });

  it('lets an admin move the due date of a debt that is still owed', () => {
    open(
      ['receivables.view', 'receivables.correct'],
      [receivable(1), receivable(2, { status: 'paid' })],
    );

    expect(root().querySelectorAll('tbody button').length).toBe(1);
    button('Change due date')!.click();
    fixture.detectChanges();
    const input = root().querySelector<HTMLInputElement>('#due-1')!;
    input.value = '2027-02-15';
    input.dispatchEvent(new Event('input'));
    button('Save')!.click();

    const req = http.expectOne('api/projects/4/receivables/1');
    expect(req.request.method).toBe('PATCH');
    expect(req.request.body).toEqual({ due_date: '2027-02-15' });
    req.flush(receivable(1, { due_date: '2027-02-15' }));
    http.expectOne(listUrl()).flush(page([receivable(1, { due_date: '2027-02-15' })]));
    fixture.detectChanges();

    expect(root().textContent).toContain('2027-02-15');
  });

  it("shows the server's reason when it refuses", () => {
    open(['receivables.view', 'receivables.correct']);

    button('Change due date')!.click();
    fixture.detectChanges();
    button('Save')!.click();
    http
      .expectOne('api/projects/4/receivables/1')
      .flush(
        { message: 'Only a debt that is still owed can change its due date.' },
        { status: 409, statusText: 'Conflict' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role=alert]')?.textContent).toContain('still owed');
  });
});
