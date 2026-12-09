import { expect, test } from '@playwright/test';

/** The dashboard has a tab per category, a period filter and the comparison (ATB-14.2), against a stubbed API. */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

const dashboard = (category: string, preset: string) => ({
  category,
  period: { from: '2026-12-01', to: '2026-12-09', days: 9 },
  previous: { from: '2026-11-22', to: '2026-11-30', days: 9 },
  indicators:
    category === 'sales'
      ? [
          {
            key: 'revenue',
            format: 'money',
            higher_is_better: true,
            has_detail: true,
            alert: false,
            value: preset === 'last_7_days' ? '900' : '12500.5',
            previous: '10000',
            change: '25.0',
          },
        ]
      : [],
});

test.describe('dashboard', () => {
  test('switches category and period and shows the comparison', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['stats.sales.view', 'stats.purchases.view', 'stats.inventory.view'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-09', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/dashboard/sales/revenue?*', (route) =>
      route.fulfill({
        json: {
          key: 'revenue',
          period: { from: '2026-12-01', to: '2026-12-09', days: 9 },
          columns: [
            { key: 'product', format: 'text' },
            { key: 'margin', format: 'percent' },
          ],
          rows: [{ product: 'Fungicide', margin: '20.00' }],
        },
      }),
    );
    await page.route('**/api/projects/4/dashboard?*', (route) => {
      const url = new URL(route.request().url());
      return route.fulfill({
        json: dashboard(url.searchParams.get('category')!, url.searchParams.get('preset')!),
      });
    });

    await page.goto('/projects/4/dashboard');
    await expect(page.getByRole('tab', { name: 'Sales' })).toHaveAttribute('aria-selected', 'true');
    await expect(page.getByRole('tab', { name: 'Finance' })).toHaveCount(0);
    await expect(page.getByText('RD$ 12,500.50')).toBeVisible();
    await expect(page.getByText('+25.0%')).toBeVisible();

    await page.getByRole('button', { name: 'Show details' }).click();
    await expect(page.getByRole('cell', { name: 'Fungicide' })).toBeVisible();
    await expect(page.getByRole('cell', { name: '20%' })).toBeVisible();
    await page.getByRole('button', { name: 'Hide details' }).click();
    await expect(page.getByRole('cell', { name: 'Fungicide' })).toHaveCount(0);

    await page.getByLabel('Period').selectOption('last_7_days');
    await expect(page.getByText('RD$ 900.00')).toBeVisible();

    await page.getByRole('tab', { name: 'Purchases' }).click();
    await expect(page.getByText('There are no indicators in this category yet.')).toBeVisible();
  });
});
