import { expect, test } from '@playwright/test';

/** Managing product categories against a stubbed API (ATB-3.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

test.describe('categories', () => {
  test('an operator adds a category and sees it in the list', async ({ page }) => {
    const list = [{ id: 1, name: 'Fungicides' }];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['categories.view', 'categories.create', 'categories.update'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/categories', async (route) => {
      if (route.request().method() === 'POST') {
        const created = { id: 2, name: (route.request().postDataJSON() as { name: string }).name };
        list.push(created);
        return route.fulfill({ status: 201, json: created });
      }
      return route.fulfill({ json: list });
    });

    await page.goto('/projects/4/categories');
    await expect(page.getByRole('rowheader', { name: 'Fungicides' })).toBeVisible();
    await expect(page.getByRole('button', { name: /^Delete/ })).toHaveCount(0);

    await page.getByLabel('Name', { exact: true }).fill('Seeds');
    await page.getByRole('button', { name: 'Add category' }).click();

    await expect(page.getByRole('rowheader', { name: 'Seeds' })).toBeVisible();
  });
});
