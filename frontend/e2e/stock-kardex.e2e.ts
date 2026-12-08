import { expect, test } from '@playwright/test';

/** The kardex of a product lists its movements with the balance after each (ATB-7.7). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'viewer' }],
};

test('shows the movements of a product with the running balance', async ({ page }) => {
  await page.route('**/api/user', (route) => route.fulfill({ json: user }));
  await page.route('**/api/projects/4', (route) =>
    route.fulfill({ json: { id: 4, name: 'Cibao', role: 'viewer', permissions: ['stock.view'] } }),
  );
  await page.route('**/api/projects/4/exchange-rates/today', (route) =>
    route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
  );
  await page.route('**/api/projects/4/warehouses', (route) => route.fulfill({ json: [] }));
  await page.route('**/api/projects/4/stock/products/7/kardex?**', (route) =>
    route.fulfill({
      json: {
        product: { id: 7, code: 'FUN-001', name: 'Copper fungicide' },
        data: [
          {
            id: 2,
            created_at: '2026-12-08T10:03:00Z',
            type: 'issue',
            quantity: '-8.000',
            balance: '42.000',
            batch: { id: 11, batch_number: 'L1' },
            location: { id: 1, name: 'General', warehouse: 'Main' },
            note: null,
            created_by: 'Ana',
          },
          {
            id: 1,
            created_at: '2026-12-08T10:01:00Z',
            type: 'receipt',
            quantity: '50.000',
            balance: '50.000',
            batch: { id: 11, batch_number: 'L1' },
            location: { id: 1, name: 'General', warehouse: 'Main' },
            note: null,
            created_by: 'Ana',
          },
        ],
        meta: { current_page: 1, last_page: 1, per_page: 25, total: 2 },
      },
    }),
  );

  await page.goto('/projects/4/stock/products/7/kardex');
  await expect(page.getByRole('heading', { name: 'Kardex of Copper fungicide' })).toBeVisible();
  await expect(page.getByRole('row', { name: /Issue.*-8\.000.*42\.000/ })).toBeVisible();
  await expect(page.getByRole('row', { name: /Receipt.*\+50\.000.*50\.000/ })).toBeVisible();
});
