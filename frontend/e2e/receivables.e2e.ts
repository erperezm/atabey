import { expect, test } from '@playwright/test';

/** An admin sees who owes what on credit invoices and moves a due date (ATB-11.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};
const invoice = (id: number, overrides: Record<string, unknown> = {}) => ({
  id,
  invoice: `INV-00000${id}`,
  customer: { id: 2, name: 'Colmado Rosa' },
  issued_on: '2026-10-01',
  due_date: '2026-10-31',
  total: '236.00',
  amount_paid: '0.00',
  balance: '236.00',
  status: 'open',
  overdue: true,
  days_overdue: 38,
  ...overrides,
});
const pageOf = (data: unknown[]) => ({
  data,
  meta: { current_page: 1, last_page: 1, per_page: 25, total: data.length },
});

test.describe('accounts receivable', () => {
  test('lists credit invoices, filters the overdue ones and moves a due date', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'admin',
          permissions: ['receivables.view', 'receivables.correct'],
        },
      }),
    );
    await page.route('**/api/projects/4/receivables?**', (route) => {
      const overdueOnly = route.request().url().includes('overdue=1');
      return route.fulfill({
        json: pageOf(
          overdueOnly
            ? [invoice(1)]
            : [invoice(1), invoice(2, { overdue: false, due_date: '2027-01-04' })],
        ),
      });
    });
    await page.route('**/api/projects/4/receivables/1', (route) => {
      sent = route.request().postDataJSON();
      return route.fulfill({ json: invoice(1, { due_date: '2026-12-20', overdue: false }) });
    });

    await page.goto('/projects/4/receivables');
    await expect(page.getByText('INV-000002')).toBeVisible();
    await expect(page.getByText('38 days overdue')).toBeVisible();

    await page.getByLabel('Only overdue').check();
    await expect(page.getByText('INV-000002')).toBeHidden();

    await page.getByRole('button', { name: 'Change the due date of Colmado Rosa' }).click();
    await page.locator('#due-1').fill('2026-12-20');
    await page.getByRole('button', { name: 'Save' }).click();

    await expect.poll(() => sent).toEqual({ due_date: '2026-12-20' });
  });
});
