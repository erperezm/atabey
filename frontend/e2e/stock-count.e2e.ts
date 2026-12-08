import { expect, test } from '@playwright/test';

/** An admin counts a warehouse, types what was found and applies the difference (ATB-7.6). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test('counts a warehouse and applies the difference with a reason', async ({ page }) => {
  let sent: Record<string, unknown> | null = null;
  const made: unknown[] = [];
  await page.route('**/api/user', (route) => route.fulfill({ json: user }));
  await page.route('**/api/projects/4', (route) =>
    route.fulfill({
      json: { id: 4, name: 'Cibao', role: 'admin', permissions: ['stock.view', 'stock.count'] },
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
  await page.route('**/api/projects/4/stock/counts/sheet?**', (route) =>
    route.fulfill({
      json: {
        warehouse: { id: 1, name: 'Main' },
        data: [
          {
            batch: { id: 11, batch_number: 'L1', expiry_date: '2027-06-01' },
            product: { id: 7, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' },
            location: { id: 1, name: 'General' },
            system: '50.000',
          },
        ],
      },
    }),
  );
  await page.route('**/api/projects/4/stock/counts?**', (route) =>
    route.fulfill({
      json: {
        data: made,
        meta: { current_page: 1, last_page: 1, per_page: 25, total: made.length },
      },
    }),
  );
  await page.route('**/api/projects/4/stock/counts', (route) => {
    sent = route.request().postDataJSON();
    made.push({
      id: 1,
      created_at: '2026-12-08T10:00:00Z',
      warehouse: { id: 1, name: 'Main' },
      reason: 'Year-end count',
      created_by: 'Ana',
      lines: [],
    });
    return route.fulfill({ status: 201, json: made[0] });
  });

  await page.goto('/projects/4/stock/count');
  await page.getByLabel('Warehouse', { exact: true }).selectOption({ label: 'Main' });
  await page.getByLabel('Counted of Copper fungicide').fill('47');
  await expect(page.getByText('1 rows counted, 1 with a difference.')).toBeVisible();
  await page.getByLabel('Reason for the adjustment').fill('Year-end count');
  await page.getByRole('button', { name: 'Apply count' }).click();

  await expect(page.getByText('Year-end count · Ana')).toBeVisible();
  expect(sent).toEqual({
    warehouse_id: 1,
    reason: 'Year-end count',
    lines: [{ batch_id: 11, location_id: 1, counted: 47 }],
  });
});
