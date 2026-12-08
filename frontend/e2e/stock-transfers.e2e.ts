import { expect, test } from '@playwright/test';

/** An operator moves part of a batch to another location of the warehouse (ATB-7.3). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};
const product = { id: 7, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' };

test.describe('stock transfers', () => {
  test('moves part of a batch to another location and lists the move', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    const moves: unknown[] = [];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['stock.view', 'stock.transfer'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/stock', (route) =>
      route.fulfill({
        json: {
          data: [
            {
              product,
              quantity: '50.000',
              min_stock: '0.000',
              low: false,
              next_expiry: null,
              warehouses: [],
            },
          ],
          meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
        },
      }),
    );
    await page.route('**/api/projects/4/stock/products/7', (route) =>
      route.fulfill({
        json: {
          product,
          batches: [
            {
              id: 11,
              batch_number: 'L1',
              expiry_date: '2027-06-01',
              expired: false,
              quantity: '50.000',
              locations: [
                {
                  location_id: 1,
                  location: 'General',
                  warehouse_id: 1,
                  warehouse: 'Main',
                  quantity: '50.000',
                },
              ],
            },
          ],
        },
      }),
    );
    await page.route('**/api/projects/4/locations', (route) =>
      route.fulfill({
        json: [
          {
            id: 1,
            warehouse_id: 1,
            name: 'General',
            description: null,
            is_default: true,
            active: true,
          },
          {
            id: 2,
            warehouse_id: 1,
            name: 'Aisle 1',
            description: null,
            is_default: false,
            active: true,
          },
        ],
      }),
    );
    await page.route('**/api/projects/4/stock/transfers?**', (route) =>
      route.fulfill({
        json: {
          data: moves,
          meta: { current_page: 1, last_page: 1, per_page: 25, total: moves.length },
        },
      }),
    );
    await page.route('**/api/projects/4/stock/transfers', (route) => {
      sent = route.request().postDataJSON();
      moves.push({
        id: 1,
        created_at: '2026-12-08T10:00:00Z',
        product: { id: 7, code: 'FUN-001', name: 'Copper fungicide' },
        batch: { id: 11, batch_number: 'L1', expiry_date: '2027-06-01' },
        from: { id: 1, name: 'General', warehouse: 'Main' },
        to: { id: 2, name: 'Aisle 1', warehouse: 'Main' },
        quantity: '20.000',
        note: 'Tidy up',
        created_by: { id: 1, name: 'Ana' },
      });
      return route.fulfill({ status: 201, json: moves[0] });
    });

    await page.goto('/projects/4/stock/transfers');
    await page
      .getByLabel('Product', { exact: true })
      .selectOption({ label: 'FUN-001 · Copper fungicide' });
    await page.getByLabel('Batch', { exact: true }).selectOption({ index: 1 });
    await expect(page.getByText('Up to 50 can be moved.')).toBeVisible();
    await page.getByLabel('To', { exact: true }).selectOption({ label: 'Main / Aisle 1' });
    await page.getByLabel('Quantity', { exact: true }).fill('20');
    await page.getByLabel('Note', { exact: true }).fill('Tidy up');
    await page.getByRole('button', { name: 'Move', exact: true }).click();

    await expect(page.getByRole('row', { name: /Main \/ Aisle 1/ })).toBeVisible();
    expect(sent).toEqual({
      batch_id: 11,
      from_location_id: 1,
      to_location_id: 2,
      quantity: 20,
      note: 'Tidy up',
    });
  });
});
