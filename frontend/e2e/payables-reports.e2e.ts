import { expect, test } from '@playwright/test';

/** Reading what is owed: aging by days overdue, then a supplier's statement (ATB-10.3, ATB-10.4). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'viewer' }],
};
const row = {
  supplier: { id: 3, name: 'Agro Import SRL' },
  currency: 'DOP',
  current: '20.00',
  d1_30: '40.00',
  d31_60: '60.00',
  d61_90: '80.00',
  d90_plus: '100.00',
  total: '300.00',
};

test.describe('payables reports', () => {
  test('opens the statement of a supplier from the aging', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: { id: 4, name: 'Cibao', role: 'viewer', permissions: ['payables.view'] },
      }),
    );
    await page.route('**/api/projects/4/payables/aging**', (route) =>
      route.fulfill({
        json: { as_of: '2026-12-08', rows: [row], totals: [{ ...row, supplier: null }] },
      }),
    );
    await page.route('**/api/projects/4/suppliers/3/statement**', (route) =>
      route.fulfill({
        json: {
          supplier: { id: 3, name: 'Agro Import SRL', document_number: '131234569' },
          from: null,
          to: null,
          currencies: [
            {
              currency: 'DOP',
              opening: '0.00',
              invoiced: '3000.00',
              paid: '500.00',
              closing: '2500.00',
            },
          ],
          lines: [
            {
              date: '2026-12-01',
              type: 'invoice',
              document: 'PUR-000001',
              reference: null,
              currency: 'DOP',
              charge: '3000.00',
              payment: '0.00',
              balance: '3000.00',
            },
            {
              date: '2026-12-05',
              type: 'payment',
              document: 'SPY-000001',
              reference: null,
              currency: 'DOP',
              charge: '0.00',
              payment: '500.00',
              balance: '2500.00',
            },
          ],
        },
      }),
    );

    await page.goto('/projects/4/payables/aging');
    await expect(page.getByRole('cell', { name: '100.00' }).first()).toBeVisible();

    await page.getByRole('link', { name: 'Agro Import SRL' }).click();
    await expect(page.getByRole('heading', { name: /Agro Import SRL/ })).toBeVisible();
    await expect(page.getByRole('cell', { name: '2500.00' }).first()).toBeVisible();
  });
});
