import { expect, test } from '@playwright/test';

/** An operator voids a confirmed expense with a reason (ATB-9.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};
const expense = {
  id: 9,
  number: 'EXP-000001',
  status: 'confirmed',
  expense_date: '2026-12-05',
  category: { id: 1, name: 'Rent' },
  description: 'December rent',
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
  confirmed_at: '2026-12-05T10:00:00Z',
  voided: null as null | { at: string; by: string; reason: string },
  editable: false,
};

test.describe('expense void', () => {
  test('voids a confirmed expense with a reason', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['expenses.view', 'expenses.void'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/expense-categories', (route) =>
      route.fulfill({ json: [{ id: 1, name: 'Rent' }] }),
    );
    await page.route('**/api/projects/4/suppliers?**', (route) =>
      route.fulfill({
        json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 100, total: 0 } },
      }),
    );
    await page.route('**/api/projects/4/expenses/9', (route) => route.fulfill({ json: expense }));
    await page.route('**/api/projects/4/expenses/9/void', (route) => {
      sent = route.request().postDataJSON();
      expense.status = 'voided';
      expense.voided = { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Paid twice' };
      return route.fulfill({ json: expense });
    });

    await page.goto('/projects/4/expenses/9');
    await page.getByRole('button', { name: 'Void', exact: true }).click();
    await page.getByPlaceholder('Reason for voiding').fill('Paid twice');
    await page.getByRole('button', { name: 'Confirm void' }).click();

    await expect(page.getByText('Voided: Paid twice')).toBeVisible();
    expect(sent).toEqual({ reason: 'Paid twice' });
  });
});
