import { expect, test } from '@playwright/test';

/** The home page warns about expired and expiring batches, and the list shows them (ATB-7.5). */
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

test('the home page warns and the list shows the batches', async ({ page }) => {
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
        { id: 1, name: 'Main', description: null, is_default: true, active: true, is_mine: true },
      ],
    }),
  );
  await page.route('**/api/projects/4/stock/expiry', (route) =>
    route.fulfill({
      json: {
        warning_days: 30,
        expired_count: 1,
        expiring_count: 0,
        data: [
          {
            batch: { id: 1, batch_number: 'OLD', expiry_date: '2026-12-05' },
            product,
            status: 'expired',
            days_left: -3,
            quantity: '5.000',
            locations: [
              {
                location_id: 1,
                location: 'General',
                warehouse_id: 1,
                warehouse: 'Main',
                quantity: '5.000',
              },
            ],
          },
        ],
      },
    }),
  );

  await page.goto('/projects/4');
  await expect(page.getByText('1 expired and 0 expiring soon')).toBeVisible();
  await page.getByRole('link', { name: /1 expired/ }).click();

  await expect(page.getByRole('row', { name: /OLD.*Expired 3 days ago/ })).toBeVisible();
});
