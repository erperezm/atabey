import { expect, test } from '@playwright/test';

/** The admin posts a manual entry, against a stubbed API (ATB-16.4). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test('the admin posts a balanced manual entry', async ({ page }) => {
  let posted: unknown = null;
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
  await page.route('**/api/projects/4/accounts', (route) =>
    route.fulfill({
      json: [account(1, '1101', 'Efectivo en caja'), account(2, '6101', 'Sueldos')],
    }),
  );
  await page.route('**/api/projects/4/journal-entries', (route) => {
    if (route.request().method() === 'POST') {
      posted = route.request().postDataJSON();
      return route.fulfill({
        status: 201,
        json: {
          id: 1,
          entry_date: '2026-12-05',
          description: 'Salaries',
          reversed: false,
          lines: [],
        },
      });
    }
    return route.fulfill({ json: { data: [] } });
  });

  await page.goto('/projects/4/journal');
  await page.getByLabel('Description').fill('Salaries');
  const rows = page.locator('.lines tbody tr');
  await rows.nth(0).locator('select').selectOption({ label: '6101 · Sueldos' });
  await rows.nth(0).getByLabel('Debit').fill('100');
  await rows.nth(1).locator('select').selectOption({ label: '1101 · Efectivo en caja' });
  await rows.nth(1).getByLabel('Credit').fill('100');
  await page.getByRole('button', { name: 'Post entry' }).click();

  await expect.poll(() => posted).not.toBeNull();
  expect(posted).toMatchObject({
    description: 'Salaries',
    lines: [
      { account_id: 2, debit: '100' },
      { account_id: 1, credit: '100' },
    ],
  });
});
