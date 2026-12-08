import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';

import { translocoTesting } from '../../../testing/transloco-testing';
import { ProjectPermissions } from '../../core/projects/project-permissions';
import { ExpenseCategoriesPage } from './expense-categories-page';

const categories = [
  { id: 1, name: 'Fungicides' },
  { id: 2, name: 'Seeds' },
];

const accounts = [
  { id: 7, code: '6101', name: 'Alquiler', type: 'expense', active: true },
  { id: 8, code: '6110', name: 'Reparaciones', type: 'expense', active: true },
  { id: 9, code: '6120', name: 'Apagada', type: 'expense', active: false },
  { id: 1, code: '1101', name: 'Efectivo', type: 'asset', active: true },
];

describe('ExpenseCategoriesPage', () => {
  let fixture: ComponentFixture<ExpenseCategoriesPage>;
  let http: HttpTestingController;
  const root = () => fixture.nativeElement as HTMLElement;
  const button = (text: string) =>
    [...root().querySelectorAll('button')].find((b) => b.textContent?.includes(text));

  function open(allowed: string[]) {
    TestBed.configureTestingModule({
      imports: [ExpenseCategoriesPage, translocoTesting],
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
    fixture = TestBed.createComponent(ExpenseCategoriesPage);
    fixture.detectChanges();
    http.expectOne('api/projects/4/expense-categories').flush(categories);
    if (allowed.includes('accounts.view')) {
      http.expectOne('api/projects/4/accounts').flush(accounts);
    }
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('lists the categories and offers no buttons to someone who can only read', () => {
    open(['expense_categories.view']);

    expect(root().textContent).toContain('Fungicides');
    expect(root().textContent).toContain('Seeds');
    expect(root().querySelector('#new-name')).toBeNull();
    expect(button('Rename')).toBeUndefined();
    expect(button('Delete')).toBeUndefined();
  });

  it('adds a category and reloads the list', () => {
    open(['expense_categories.view', 'expenseCategories.create']);

    const input = root().querySelector('#new-name') as HTMLInputElement;
    input.value = ' Herbicides ';
    input.dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();

    const req = http.expectOne({ method: 'POST', url: 'api/projects/4/expense-categories' });
    expect(req.request.body).toEqual({ name: 'Herbicides' });
    req.flush({ id: 3, name: 'Herbicides' });
    http
      .expectOne('api/projects/4/expense-categories')
      .flush([...categories, { id: 3, name: 'Herbicides' }]);
    fixture.detectChanges();

    expect(root().textContent).toContain('Herbicides');
  });

  it('shows the reason when the name already exists', () => {
    open(['expense_categories.view', 'expenseCategories.create']);

    const input = root().querySelector('#new-name') as HTMLInputElement;
    input.value = 'Seeds';
    input.dispatchEvent(new Event('input'));
    (root().querySelector('button[type="submit"]') as HTMLButtonElement).click();
    http
      .expectOne({ method: 'POST', url: 'api/projects/4/expense-categories' })
      .flush(
        { errors: { name: ['The name has already been taken.'] } },
        { status: 422, statusText: 'x' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('already been taken');
  });

  it('renames a category', () => {
    open(['expense_categories.view', 'expenseCategories.update']);

    button('Rename')?.click();
    fixture.detectChanges();
    const input = root().querySelector('tbody input') as HTMLInputElement;
    expect(input.value).toBe('Fungicides');
    input.value = 'Chemicals';
    input.dispatchEvent(new Event('input'));
    button('Save')?.click();

    const req = http.expectOne({ method: 'PATCH', url: 'api/projects/4/expense-categories/1' });
    expect(req.request.body).toEqual({ name: 'Chemicals' });
    req.flush({ id: 1, name: 'Chemicals' });
    http.expectOne('api/projects/4/expense-categories').flush(categories);
  });

  it('asks for confirmation before deleting', () => {
    open(['expense_categories.view', 'expenseCategories.delete']);

    button('Delete')?.click();
    fixture.detectChanges();
    http.expectNone({ method: 'DELETE', url: 'api/projects/4/expense-categories/1' });
    button('Confirm delete')?.click();

    http.expectOne({ method: 'DELETE', url: 'api/projects/4/expense-categories/1' }).flush(null);
    http.expectOne('api/projects/4/expense-categories').flush([categories[1]]);
  });

  it('lets the admin choose the expense account of a category', () => {
    open([
      'expense_categories.view',
      'expenseCategories.update',
      'expenseCategories.create',
      'accounts.view',
      'accounts.manage',
    ]);

    const options = [...root().querySelectorAll('#new-account option')].map((o) =>
      o.textContent?.trim(),
    );
    expect(options).toEqual(['General expenses', '6101 Alquiler', '6110 Reparaciones']);

    button('Rename')?.click();
    fixture.detectChanges();
    const select = root().querySelector('tbody select') as HTMLSelectElement;
    select.value = '8';
    select.dispatchEvent(new Event('change'));
    button('Save')?.click();

    const req = http.expectOne({ method: 'PATCH', url: 'api/projects/4/expense-categories/1' });
    expect(req.request.body).toEqual({ name: 'Fungicides', account_id: 8 });
    req.flush({ id: 1, name: 'Fungicides', account_id: 8 });
    http.expectOne('api/projects/4/expense-categories').flush(categories);
  });
});
