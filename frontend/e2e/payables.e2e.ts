import { expect, test } from '@playwright/test';

/** An admin sees what is owed, finds the overdue debts and moves a due date (ATB-10.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};
const debt = (id: number, overrides: Record<string, unknown> = {}) => ({
  id,
  source: { type: 'purchase', id, number: `PUR-00000${id}`, supplier_invoice: 'A-1001' },
  supplier: { id: 1, name: 'Agro Import SRL' },
  issued_on: '2026-10-01',
  due_date: '2026-10-31',
  currency: 'DOP',
  amount: '3010.00',
  amount_paid: '0.00',
  balance: '3010.00',
  status: 'open',
  overdue: true,
  days_overdue: 38,
  ...overrides,
});
const pageOf = (data: unknown[]) => ({
  data,
  meta: { current_page: 1, last_page: 1, per_page: 25, total: data.length },
});

test.describe('accounts payable', () => {
  test('lists the debts, filters the overdue ones and moves a due date', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    let overdueAsked = false;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'admin',
          permissions: ['payables.view', 'payables.correct'],
        },
      }),
    );
    await page.route('**/api/projects/4/payables?**', (route) => {
      overdueAsked = route.request().url().includes('overdue=1');
      return route.fulfill({
        json: pageOf(
          overdueAsked ? [debt(1)] : [debt(1), debt(2, { overdue: false, due_date: '2027-01-04' })],
        ),
      });
    });
    await page.route('**/api/projects/4/payables/1', (route) => {
      sent = route.request().postDataJSON();
      return route.fulfill({ json: debt(1, { due_date: '2026-12-20', overdue: false }) });
    });

    await page.goto('/projects/4/payables');
    await expect(page.getByText('PUR-000002')).toBeVisible();
    await expect(page.getByText('38 days overdue')).toBeVisible();

    await page.getByLabel('Only overdue').check();
    await expect(page.getByText('PUR-000002')).toBeHidden();

    await page.getByRole('button', { name: 'Change the due date of Agro Import SRL' }).click();
    await page.locator('#due-1').fill('2026-12-20');
    await page.getByRole('button', { name: 'Save' }).click();

    await expect.poll(() => sent).toEqual({ due_date: '2026-12-20' });
  });
});
