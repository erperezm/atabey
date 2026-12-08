import { expect, test } from '@playwright/test';

/** The admin reads the chart of accounts and adds a sub-account, against a stubbed API (ATB-16.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test.describe('chart of accounts', () => {
  test('the admin adds a sub-account to a bank account', async ({ page }) => {
    const list = [
      {
        id: 1,
        code: '1103',
        name: 'Bancos RD$',
        name_en: 'Banks RD$',
        type: 'asset',
        parent_id: null,
        is_system: true,
        active: true,
      },
    ];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'admin',
          permissions: ['accounts.view', 'accounts.manage'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/accounts', async (route) => {
      if (route.request().method() === 'POST') {
        const body = route.request().postDataJSON() as Record<string, unknown>;
        const created = { id: 2, type: 'asset', is_system: false, active: true, ...body };
        list.push(created as (typeof list)[number]);
        return route.fulfill({ status: 201, json: created });
      }
      return route.fulfill({ json: list });
    });

    await page.goto('/projects/4/accounts');
    await expect(page.getByRole('rowheader', { name: '1103' })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Banks RD$', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Delete Banks RD$' })).toHaveCount(0);

    await page.getByLabel('Code').fill('110301');
    await page.getByLabel('Name (Spanish)').first().fill('Banco Popular');
    await page.getByLabel('Sub-account of').selectOption({ label: '1103 Banks RD$' });
    await page.getByRole('button', { name: 'Add account' }).click();

    await expect(page.getByRole('rowheader', { name: '110301' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Delete Banco Popular' })).toBeVisible();
  });
});
