import { expect, test } from '@playwright/test';

/** An operator voids an invoice with a reason (ATB-13.10). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};
const row = {
  id: 3,
  reference: 'INV-000003',
  sold_on: '2026-12-08',
  payment_type: 'cash',
  customer: { id: 1, name: 'Colmado Rosa' },
  seller: { id: 1, name: 'Ana' },
  total: '236.00',
  voided: null as null | { at: string; by: string; reason: string },
};

test.describe('sales list', () => {
  test('voids an invoice with a reason', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['sales.view', 'sales.void'],
        },
      }),
    );
    await page.route('**/api/projects/4/customers?**', (route) =>
      route.fulfill({
        json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } },
      }),
    );
    await page.route('**/api/projects/4/sales?**', (route) =>
      route.fulfill({
        json: { data: [row], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 } },
      }),
    );
    await page.route('**/api/projects/4/sales/3/void', (route) => {
      sent = route.request().postDataJSON();
      row.voided = { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Wrong customer' };
      return route.fulfill({ json: {} });
    });

    await page.goto('/projects/4/sales');
    await expect(page.getByRole('row', { name: /INV-000003/ })).toContainText('Colmado Rosa');
    await page.getByRole('button', { name: 'Void', exact: true }).click();
    await page.getByPlaceholder('Reason for voiding').fill('Wrong customer');
    await page.getByRole('button', { name: 'Confirm void' }).click();

    await expect(page.getByText('Voided: Wrong customer')).toBeVisible();
    expect(sent).toEqual({ reason: 'Wrong customer' });
  });
});
