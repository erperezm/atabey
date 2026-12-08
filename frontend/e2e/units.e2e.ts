import { expect, test } from '@playwright/test';

/** Managing product units against a stubbed API (ATB-3.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

test.describe('units', () => {
  test('an operator adds a unit with its symbol and sees it in the list', async ({ page }) => {
    const list = [{ id: 1, name: 'Bag', symbol: 'bag' }];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['units.view', 'units.create', 'units.update'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/units', async (route) => {
      if (route.request().method() === 'POST') {
        const created = {
          id: 2,
          ...(route.request().postDataJSON() as { name: string; symbol: string }),
        };
        list.push(created);
        return route.fulfill({ status: 201, json: created });
      }
      return route.fulfill({ json: list });
    });

    await page.goto('/projects/4/units');
    await expect(page.getByRole('rowheader', { name: 'Bag' })).toBeVisible();
    await expect(page.getByRole('button', { name: /^Delete/ })).toHaveCount(0);

    await page.getByLabel('Name', { exact: true }).fill('Liter');
    await page.getByLabel('Symbol', { exact: true }).fill('L');
    await page.getByRole('button', { name: 'Add unit' }).click();

    await expect(page.getByRole('rowheader', { name: 'Liter' })).toBeVisible();
  });
});
