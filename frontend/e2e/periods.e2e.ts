import { expect, test } from '@playwright/test';

/** The admin closes a month of the books, against a stubbed API (ATB-16.6). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test('the admin closes a month', async ({ page }) => {
  let months: { month: string; closed_at: string }[] = [];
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
  await page.route('**/api/projects/4/accounting-periods', (route) => {
    if (route.request().method() === 'POST') {
      posted = route.request().postDataJSON();
      months = [{ month: '2026-10', closed_at: '2026-11-03T14:00:00+00:00' }];
      return route.fulfill({ status: 201, json: months[0] });
    }
    return route.fulfill({ json: { data: months } });
  });

  await page.goto('/projects/4/periods');
  await page.getByLabel('Month').fill('2026-10');
  await page.getByRole('button', { name: 'Close month' }).click();

  await expect.poll(() => posted).toEqual({ month: '2026-10' });
  await expect(page.getByRole('row', { name: /2026-10/ })).toBeVisible();
});
