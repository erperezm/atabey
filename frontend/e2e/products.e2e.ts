import { expect, test } from '@playwright/test';

/** Creating a product and seeing it in the list, against a stubbed API (ATB-3.3). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

const category = { id: 1, name: 'Fungicides' };
const unit = { id: 7, name: 'Bottle', symbol: 'btl' };

test.describe('products', () => {
  test('an operator creates a product and finds it in the list', async ({ page }) => {
    const list: unknown[] = [];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['products.view', 'products.create', 'products.update'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/categories', (route) =>
      route.fulfill({ json: [category] }),
    );
    await page.route('**/api/projects/4/units', (route) => route.fulfill({ json: [unit] }));
    await page.route(/\/api\/projects\/4\/products(\?.*)?$/, async (route) => {
      if (route.request().method() === 'POST') {
        const sent = route.request().postDataJSON() as Record<string, unknown>;
        const created = {
          id: 1,
          ...sent,
          category,
          unit,
          min_stock: '5.000',
          weight_per_unit: null,
        };
        list.push(created);
        return route.fulfill({ status: 201, json: created });
      }
      return route.fulfill({
        json: {
          data: list,
          meta: { current_page: 1, last_page: 1, per_page: 25, total: list.length },
        },
      });
    });

    await page.goto('/projects/4/products');
    await expect(page.getByText('There are no products yet.')).toBeVisible();

    await page.getByRole('link', { name: 'Add product' }).click();
    await page.getByLabel('Code', { exact: true }).fill('FUN-1');
    await page.getByLabel('Name', { exact: true }).fill('Copper fungicide');
    await page.getByLabel('Category', { exact: true }).selectOption({ label: 'Fungicides' });
    await page.getByLabel('Unit', { exact: true }).selectOption({ label: 'Bottle (btl)' });
    await page.getByLabel('Minimum stock').fill('5');
    await page.getByRole('button', { name: 'Save product' }).click();

    await expect(page).toHaveURL(/\/projects\/4\/products$/);
    await expect(page.getByRole('rowheader', { name: 'FUN-1' })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Copper fungicide', exact: true })).toBeVisible();
  });
});
