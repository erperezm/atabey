import { expect, test } from '@playwright/test';

/** The admin adds a monthly expense, against a stubbed API (ATB-5.9). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test('the admin adds a monthly expense', async ({ page }) => {
  let items: unknown[] = [];
  let posted: Record<string, unknown> | null = null;
  await page.route('**/api/user', (route) => route.fulfill({ json: user }));
  await page.route('**/api/projects/4', (route) =>
    route.fulfill({
      json: { id: 4, name: 'Cibao', role: 'admin', permissions: ['recurring_expenses.manage'] },
    }),
  );
  await page.route('**/api/projects/4/expense-categories', (route) =>
    route.fulfill({ json: [{ id: 1, name: 'Rent', account_id: null }] }),
  );
  await page.route('**/api/projects/4/suppliers**', (route) =>
    route.fulfill({ json: { data: [], meta: {} } }),
  );
  await page.route('**/api/projects/4/recurring-expenses', (route) => {
    if (route.request().method() === 'POST') {
      posted = route.request().postDataJSON() as Record<string, unknown>;
      const created = {
        id: 1,
        category: { id: 1, name: 'Rent' },
        description: 'Office rent',
        supplier: null,
        type_606: null,
        payment_terms: 'cash',
        currency: 'DOP',
        amount: '25000.00',
        day_of_month: 1,
        active: true,
        last_generated_month: null,
      };
      items = [created];
      return route.fulfill({ status: 201, json: created });
    }
    return route.fulfill({ json: { data: items } });
  });

  await page.goto('/projects/4/recurring-expenses');
  await page.getByLabel('Description').fill('Office rent');
  await page.getByLabel('Category').selectOption({ label: 'Rent' });
  await page.getByLabel('Amount').fill('25000');
  await page.getByRole('button', { name: 'Save' }).click();

  await expect.poll(() => posted).toMatchObject({ description: 'Office rent', day_of_month: 1 });
  await expect(page.getByRole('row', { name: /Office rent/ })).toBeVisible();
});
