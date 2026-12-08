import { expect, test } from '@playwright/test';

/** An operator writes off part of a batch with a reason and sees it listed with its cost (ATB-7.4). */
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

test.describe('shrinkage', () => {
  test('writes off part of a batch with a reason and lists it', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    const written: unknown[] = [];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['stock.view', 'stock.shrink', 'cost.view', 'shrinkage_reasons.view'],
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
              in_transit: '0.000',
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
    await page.route('**/api/projects/4/shrinkage-reasons', (route) =>
      route.fulfill({
        json: [
          { id: 1, name: 'Expired' },
          { id: 2, name: 'Damaged' },
        ],
      }),
    );
    await page.route('**/api/projects/4/stock/shrinkages?**', (route) =>
      route.fulfill({
        json: {
          data: written,
          meta: { current_page: 1, last_page: 1, per_page: 25, total: written.length },
        },
      }),
    );
    await page.route('**/api/projects/4/stock/shrinkages', (route) => {
      sent = route.request().postDataJSON();
      written.push({
        id: 1,
        created_at: '2026-12-08T10:00:00Z',
        batch: { id: 11, batch_number: 'L1', expiry_date: '2027-06-01', product },
        location: { id: 1, name: 'General', warehouse: { id: 1, name: 'Main' } },
        reason: { id: 1, name: 'Expired' },
        quantity: '3.500',
        note: 'Past date',
        created_by: 'Ana',
        unit_cost: '10.0000',
        total_cost: '35.00',
      });
      return route.fulfill({ status: 201, json: written[0] });
    });

    await page.goto('/projects/4/stock/shrinkage');
    await page
      .getByLabel('Product', { exact: true })
      .selectOption({ label: 'FUN-001 · Copper fungicide' });
    await page.getByLabel('Batch', { exact: true }).selectOption({ index: 1 });
    await expect(page.getByText('Up to 50 can be written off.')).toBeVisible();
    await page.getByLabel('Reason', { exact: true }).selectOption({ label: 'Expired' });
    await page.getByLabel('Quantity', { exact: true }).fill('3.5');
    await page.getByLabel('Note', { exact: true }).fill('Past date');
    await page.getByRole('button', { name: 'Write off', exact: true }).click();

    await expect(page.getByRole('row', { name: /Expired.*35\.00/ })).toBeVisible();
    expect(sent).toEqual({
      batch_id: 11,
      location_id: 1,
      shrinkage_reason_id: 1,
      quantity: 3.5,
      note: 'Past date',
    });
  });
});
