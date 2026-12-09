import { expect, test } from '@playwright/test';

/** The operator records a partial return of a sale, against a stubbed API (ATB-8.4). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

test('the operator records a partial return', async ({ page }) => {
  let posted: Record<string, unknown> | null = null;
  await page.route('**/api/user', (route) => route.fulfill({ json: user }));
  await page.route('**/api/projects/4', (route) =>
    route.fulfill({
      json: {
        id: 4,
        name: 'Cibao',
        role: 'operator',
        permissions: ['sales.view', 'sale_returns.create'],
      },
    }),
  );
  await page.route('**/api/projects/4/sales/9/returnable', (route) =>
    route.fulfill({
      json: {
        sale: {
          id: 9,
          reference: 'INV-000009',
          sold_on: '2026-12-01',
          payment_type: 'cash',
          customer: null,
          voided: false,
          owed: '0.00',
        },
        lines: [
          {
            sale_line_id: 21,
            product: { id: 1, code: 'FUN-1', name: 'Copper' },
            packaging: null,
            unit_price: '100.0000',
            total: '236.00',
            sold: '2.000',
            returned: '0.000',
            remaining: '2.000',
          },
        ],
      },
    }),
  );
  await page.route('**/api/projects/4/sales/9/returns', (route) => {
    posted = route.request().postDataJSON() as Record<string, unknown>;
    return route.fulfill({ status: 201, json: { id: 1, reference: 'RET-000001' } });
  });
  await page.route('**/api/projects/4/sales?**', (route) =>
    route.fulfill({
      json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } },
    }),
  );
  await page.route('**/api/projects/4/customers**', (route) =>
    route.fulfill({
      json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 100, total: 0 } },
    }),
  );

  await page.goto('/projects/4/sales/9/return');
  await page.getByLabel('Quantity of Copper to return').fill('1');
  await page.getByLabel('Reason').fill('Damaged');
  await page.getByRole('button', { name: 'Record return' }).click();

  await expect
    .poll(() => posted)
    .toMatchObject({ reason: 'Damaged', lines: [{ sale_line_id: 21, quantity: 1 }] });
});
