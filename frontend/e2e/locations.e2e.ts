import { expect, test } from '@playwright/test';

/** The admin adds a warehouse location against a stubbed API (ATB-7.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test.describe('locations', () => {
  test('the admin adds a location; the general one cannot be deleted', async ({ page }) => {
    let posted: unknown;
    const list = [
      {
        id: 1,
        warehouse_id: 1,
        name: 'General',
        description: null,
        is_default: true,
        active: true,
      },
    ];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: { id: 4, name: 'Cibao', role: 'admin', permissions: ['locations.manage'] },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/warehouses', (route) =>
      route.fulfill({
        json: [
          {
            id: 1,
            name: 'Main warehouse',
            description: null,
            is_default: true,
            active: true,
            is_mine: true,
          },
          {
            id: 2,
            name: 'Annex building',
            description: null,
            is_default: false,
            active: true,
            is_mine: false,
          },
        ],
      }),
    );
    await page.route('**/api/projects/4/locations', async (route) => {
      if (route.request().method() === 'POST') {
        posted = route.request().postDataJSON();
        const created = {
          id: 2,
          is_default: false,
          active: true,
          ...(route.request().postDataJSON() as { name: string; description: string | null }),
        };
        list.push(created as (typeof list)[number]);
        return route.fulfill({ status: 201, json: created });
      }
      return route.fulfill({ json: list });
    });

    await page.goto('/projects/4/locations');
    await expect(page.getByRole('rowheader', { name: /General/ })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Delete General' })).toHaveCount(0);

    await page.getByLabel('Warehouse', { exact: true }).selectOption({ label: 'Annex building' });
    await page.getByLabel('Name', { exact: true }).fill('Annex');
    await page.getByLabel('Description', { exact: true }).fill('Behind the office');
    await page.getByRole('button', { name: 'Add location' }).click();

    await expect(page.getByRole('rowheader', { name: 'Annex' })).toBeVisible();
    expect(posted).toMatchObject({ warehouse_id: 2, name: 'Annex' });
    await expect(page.getByRole('button', { name: 'Delete Annex' })).toBeVisible();
  });
});
