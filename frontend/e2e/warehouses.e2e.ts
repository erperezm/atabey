import { expect, test } from '@playwright/test';

/** The admin adds a warehouse and picks the one they work in, against a stubbed API (ATB-7.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test.describe('warehouses', () => {
  test('the admin adds a warehouse and chooses where they work', async ({ page }) => {
    const list = [
      { id: 1, name: 'Main warehouse', description: null, is_default: true, active: true },
    ].map((w) => ({ ...w, is_mine: true }));
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: { id: 4, name: 'Cibao', role: 'admin', permissions: ['warehouses.manage'] },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/warehouses/mine', (route) => {
      list.forEach((w) => (w.is_mine = w.id === 2));
      return route.fulfill({ json: list[1] });
    });
    await page.route('**/api/projects/4/warehouses', async (route) => {
      if (route.request().method() === 'POST') {
        const body = route.request().postDataJSON() as { name: string; description: string | null };
        const created = { id: 2, is_default: false, active: true, is_mine: false, ...body };
        list.push(created);
        return route.fulfill({ status: 201, json: created });
      }
      return route.fulfill({ json: list });
    });

    await page.goto('/projects/4/warehouses');
    await expect(page.getByRole('rowheader', { name: /Main warehouse/ })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Delete Main warehouse' })).toHaveCount(0);

    await page.getByLabel('Name', { exact: true }).fill('Annex building');
    await page.getByRole('button', { name: 'Add warehouse' }).click();
    await expect(page.getByRole('rowheader', { name: 'Annex building' })).toBeVisible();

    await page.getByRole('button', { name: 'Work in Annex building' }).click();
    await expect(
      page.getByRole('rowheader', { name: /Annex building.*You work here/ }),
    ).toBeVisible();
  });
});
