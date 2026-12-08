import { expect, test } from '@playwright/test';

/** The admin points a job of the books at another account, against a stubbed API (ATB-16.2). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};
const account = (id: number, code: string, name: string) => ({
  id,
  code,
  name,
  name_en: null,
  type: 'asset',
  parent_id: null,
  is_system: true,
  active: true,
});

test.describe('account mapping', () => {
  test('the admin chooses the bank account used for bank payments', async ({ page }) => {
    const mapping = { role: 'bank', operation: 'money', type: 'asset', account_id: 2 };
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
    await page.route('**/api/projects/4/accounts', (route) =>
      route.fulfill({
        json: [account(2, '1103', 'Bancos'), account(5, '110301', 'Banco Popular')],
      }),
    );
    await page.route('**/api/projects/4/account-mappings', (route) =>
      route.fulfill({ json: [mapping] }),
    );
    await page.route('**/api/projects/4/account-mappings/bank', (route) => {
      mapping.account_id = (route.request().postDataJSON() as { account_id: number }).account_id;
      return route.fulfill({ json: mapping });
    });

    await page.goto('/projects/4/accounts/mapping');
    const bank = page.getByLabel('Bank (RD$)');
    await expect(bank).toHaveValue('2');

    await bank.selectOption({ label: '110301 Banco Popular' });
    await expect.poll(() => mapping.account_id).toBe(5);
    await expect(bank).toHaveValue('5');
  });
});
