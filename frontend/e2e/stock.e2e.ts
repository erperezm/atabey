import { expect, test } from '@playwright/test';

/** A member reads the stock and opens the batches of a product, against a stubbed API (ATB-7.2). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'viewer' }],
};
const product = { id: 7, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' };

test.describe('stock', () => {
  test('shows the summary, filters by warehouse and opens the batches', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: { id: 4, name: 'Cibao', role: 'viewer', permissions: ['stock.view'] },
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
            name: 'Annex',
            description: null,
            is_default: false,
            active: true,
            is_mine: false,
          },
        ],
      }),
    );
    let warehouseFilter: string | null = null;
    await page.route('**/api/projects/4/stock?**', (route) => {
      warehouseFilter = new URL(route.request().url()).searchParams.get('warehouse_id');
      return route.fulfill({
        json: {
          data: [
            {
              product,
              quantity: warehouseFilter ? '3.500' : '7.500',
              min_stock: '10.000',
              low: true,
              next_expiry: '2027-01-15',
              warehouses: [{ warehouse_id: 2, warehouse: 'Annex', quantity: '3.500' }],
            },
          ],
          meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
        },
      });
    });
    await page.route('**/api/projects/4/stock/products/7', (route) =>
      route.fulfill({
        json: {
          product,
          batches: [
            {
              id: 1,
              batch_number: 'LOT-9',
              expiry_date: '2027-01-15',
              expired: false,
              quantity: '3.500',
              locations: [
                {
                  location_id: 5,
                  location: 'Aisle 1',
                  warehouse_id: 2,
                  warehouse: 'Annex',
                  quantity: '3.500',
                },
              ],
            },
          ],
        },
      }),
    );

    await page.goto('/projects/4/stock');
    await expect(page.getByRole('rowheader', { name: /Copper fungicide/ })).toBeVisible();
    await expect(page.getByText('7.500 Bottle')).toBeVisible();

    await page.getByLabel('Warehouse', { exact: true }).selectOption({ label: 'Annex' });
    await expect(page.getByText('3.500 Bottle')).toBeVisible();

    await page.getByRole('button', { name: 'Batches of Copper fungicide' }).click();
    await expect(page.getByRole('rowheader', { name: 'LOT-9' })).toBeVisible();
    await expect(page.getByText('Annex / Aisle 1: 3.500')).toBeVisible();
  });
});
