import { expect, test } from '@playwright/test';

/** The admin gives an operator the finance statistics (ATB-14.1), against a stubbed API. */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};
const categories = [
  'stats.sales.view',
  'stats.purchases.view',
  'stats.inventory.view',
  'stats.finance.view',
];

test.describe('statistics access', () => {
  test('the admin grants the finance category to an operator', async ({ page }) => {
    let granted: string[] = [];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({ json: { id: 4, name: 'Cibao', role: 'admin', permissions: [] } }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-09', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/stats-access', (route) =>
      route.fulfill({
        json: {
          categories,
          members: [
            {
              user_id: 2,
              name: 'Luis',
              role: 'operator',
              from_role: categories.slice(0, 3),
              granted,
            },
          ],
        },
      }),
    );
    await page.route('**/api/projects/4/stats-access/2', (route) => {
      granted = route.request().postDataJSON().granted;
      return route.fulfill({ json: { granted } });
    });

    await page.goto('/projects/4/stats-access');
    await expect(page.getByLabel('Luis: Sales')).toBeDisabled();
    await page.getByLabel('Luis: Finance').check();

    await expect(page.getByLabel('Luis: Finance')).toBeChecked();
    expect(granted).toEqual(['stats.finance.view']);
  });
});
