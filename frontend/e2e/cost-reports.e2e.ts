import { expect, test } from '@playwright/test';

/** An admin reads what a purchase earned and what the stock is worth (ATB-12.1, ATB-12.2). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test.describe('cost reports', () => {
  test.beforeEach(async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: { id: 4, name: 'Cibao', role: 'admin', permissions: ['reports.view'] },
      }),
    );
  });

  test('shows the profitability of a purchase and filters by date', async ({ page }) => {
    let url = '';
    await page.route('**/api/projects/4/reports/purchase-profitability**', (route) => {
      url = route.request().url();
      return route.fulfill({
        json: {
          data: [
            {
              purchase: {
                id: 1,
                number: 1,
                reference: 'PUR-000001',
                date: '2026-12-05',
                supplier: 'Agro Import SRL',
                origin: null,
              },
              received_quantity: '20.000',
              invested: '3000.00',
              sold_quantity: '5.000',
              sales: '1000.00',
              cost_of_sales: '750.00',
              profit: '250.00',
              margin: '25.00',
              stock_quantity: '13.000',
              stock_value: '1950.00',
              lost_quantity: '2.000',
              lost_cost: '300.00',
              batches: [],
            },
          ],
        },
      });
    });

    await page.goto('/projects/4/reports/purchase-profitability');
    await expect(page.getByRole('row', { name: /PUR-000001/ })).toContainText('25.00%');

    await page.getByLabel('From').fill('2026-12-01');
    await page.getByRole('button', { name: 'Show' }).click();
    await expect.poll(() => url).toContain('from=2026-12-01');
  });

  test('shows what each product earned', async ({ page }) => {
    await page.route('**/api/projects/4/reports/product-profitability**', (route) =>
      route.fulfill({
        json: {
          data: [
            {
              product: { id: 1, code: 'FUN-001', name: 'Fungicide' },
              sold_quantity: '8.000',
              sales: '1600.00',
              cost: '1200.00',
              profit: '400.00',
              margin: '25.00',
            },
          ],
        },
      }),
    );

    await page.goto('/projects/4/reports/product-profitability');
    await expect(page.getByRole('row', { name: /Fungicide/ })).toContainText('25.00%');
    await expect(page.getByRole('link', { name: 'Excel' })).toHaveAttribute('href', /format=xlsx/);
    await expect(page.getByRole('link', { name: 'PDF' })).toHaveAttribute('href', /format=pdf/);
  });

  test('compares the projects of the user', async ({ page }) => {
    await page.route('**/api/reports/projects-comparison**', (route) =>
      route.fulfill({
        json: {
          data: [
            {
              project: { id: 4, name: 'Cibao' },
              sales: '1000.00',
              cost: '750.00',
              profit: '250.00',
              margin: '25.00',
              inventory_value: '2250.00',
              receivable: '300.00',
              payable: '120.00',
            },
          ],
        },
      }),
    );

    await page.goto('/reports/projects-comparison');
    await expect(page.getByRole('row', { name: /Cibao/ })).toContainText('2250.00');
  });

  test('shows sales by period and asks again when the grouping changes', async ({ page }) => {
    let url = '';
    const figures = { sales: '1600.00', cost: '1200.00', profit: '400.00', margin: '25.00' };
    await page.route('**/api/projects/4/reports/sales-by-period**', (route) => {
      url = route.request().url();
      return route.fulfill({
        json: {
          period: { from: '2026-12-01', to: '2026-12-09', days: 9 },
          granularity: 'day',
          rows: [{ period: '2026-12-05', ...figures }],
          total: figures,
          previous: { sales: '0.00', cost: '0.00', profit: '0.00', margin: null },
        },
      });
    });

    await page.goto('/projects/4/reports/sales-by-period');
    await expect(page.getByRole('row', { name: /2026-12-05/ })).toContainText('1600.00');

    await page.getByLabel('Group by').selectOption('month');
    await page.getByRole('button', { name: 'Show' }).click();
    await expect.poll(() => url).toContain('granularity=month');
  });

  test('shows the value of the stock per warehouse', async ({ page }) => {
    await page.route('**/api/projects/4/reports/inventory-valuation', (route) =>
      route.fulfill({
        json: {
          total: '3000.00',
          warehouses: [{ id: 1, name: 'Main', value: '3000.00', in_transit: '0.00' }],
          rows: [
            {
              warehouse: { id: 1, name: 'Main' },
              product: { id: 1, name: 'Fungicide' },
              batch: { id: 1, number: 'L-1' },
              location: 'General',
              in_transit: false,
              quantity: '20.000',
              unit_cost: '150.0000',
              value: '3000.00',
            },
          ],
        },
      }),
    );

    await page.goto('/projects/4/reports/inventory-valuation');
    await expect(page.getByRole('row', { name: /Fungicide/ })).toContainText('3000.00');
    await expect(page.getByText('RD$ 3000.00')).toBeVisible();
  });
});
