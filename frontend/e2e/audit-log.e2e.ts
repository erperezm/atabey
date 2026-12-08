import { expect, test } from '@playwright/test';

/** Browsing the audit log against a stubbed API (ATB-9.4). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

const entry = (id: number, module: string, action: string) => ({
  id,
  date: '2026-12-08T10:00:00-04:00',
  user: { id: 2, name: 'Bea' },
  module,
  action,
  description: action,
  subject: { type: 'daily_rate', id },
  old: { dop_per_usd: '58.000000' },
  new: { dop_per_usd: '60.000000' },
  properties: {},
});

test.describe('audit log', () => {
  test('the admin filters the log by module', async ({ page }) => {
    let lastQuery = '';
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: { id: 4, name: 'Cibao', role: 'admin', permissions: ['audit.view'] },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/audit-log/options', (route) =>
      route.fulfill({
        json: {
          users: [{ id: 2, name: 'Bea' }],
          modules: ['exchange_rates', 'members'],
          actions: ['created', 'updated'],
        },
      }),
    );
    await page.route('**/api/projects/4/audit-log?*', (route) => {
      lastQuery = route.request().url();
      const members = lastQuery.includes('module=members');
      return route.fulfill({
        json: {
          data: [
            members ? entry(2, 'members', 'member_added') : entry(1, 'exchange_rates', 'updated'),
          ],
          meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
        },
      });
    });

    await page.goto('/projects/4/audit-log');
    await expect(
      page.locator('app-audit-entry-list').getByText('updated', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText('60.000000')).toBeVisible();

    await page.getByLabel('Module').selectOption('members');
    await page.getByRole('button', { name: 'Filter' }).click();

    await expect(
      page.locator('app-audit-entry-list').getByText('member_added', { exact: true }),
    ).toBeVisible();
    expect(lastQuery).toContain('module=members');
  });

  test('says so when the server refuses (not an admin)', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/audit-log/options', (route) =>
      route.fulfill({ status: 403, json: {} }),
    );
    await page.route('**/api/projects/4/audit-log?*', (route) =>
      route.fulfill({ status: 403, json: {} }),
    );

    await page.goto('/projects/4/audit-log');

    await expect(page.getByText('The audit log could not be loaded.')).toBeVisible();
  });
});
