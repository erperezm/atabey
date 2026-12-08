import { expect, test } from '@playwright/test';

/** An admin reads what customers owe by days overdue and opens one customer's statement (ATB-11.3, ATB-11.4). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};
const row = {
  customer: { id: 2, name: 'Colmado Rosa' },
  current: '0.00',
  d1_30: '236.00',
  d31_60: '0.00',
  d61_90: '0.00',
  d90_plus: '118.00',
  total: '354.00',
};

test.describe('receivables reports', () => {
  test('opens the statement of a customer from the aging', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: { id: 4, name: 'Cibao', role: 'admin', permissions: ['receivables.view'] },
      }),
    );
    await page.route('**/api/projects/4/receivables/aging**', (route) =>
      route.fulfill({ json: { as_of: '2026-12-08', rows: [row], totals: row } }),
    );
    await page.route('**/api/projects/4/customers/2/statement**', (route) =>
      route.fulfill({
        json: {
          customer: { id: 2, name: 'Colmado Rosa', document_number: null },
          from: null,
          to: null,
          opening: '0.00',
          invoiced: '354.00',
          paid: '0.00',
          closing: '354.00',
          lines: [
            {
              date: '2026-10-01',
              type: 'invoice',
              document: 'INV-000001',
              reference: null,
              charge: '354.00',
              payment: '0.00',
              balance: '354.00',
            },
          ],
        },
      }),
    );

    await page.goto('/projects/4/receivables/aging');
    await expect(page.getByRole('row', { name: /Colmado Rosa/ })).toContainText('354.00');
    await page.getByRole('link', { name: 'Colmado Rosa' }).click();

    await expect(page.getByRole('heading', { name: 'Statement of Colmado Rosa' })).toBeVisible();
    await expect(page.getByRole('row', { name: /INV-000001/ })).toContainText('354.00');
  });
});
