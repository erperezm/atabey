import { expect, test } from '@playwright/test';

/** Choosing the active project against a stubbed API (ATB-2.3). */
const user = (lastProject: number | null, projects = both) => ({
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: lastProject,
  projects,
});

const both = [
  { id: 1, name: 'Abonos del Cibao', role: 'admin' },
  { id: 2, name: 'Agroquímicos Norte', role: 'viewer' },
];

test.describe('active project', () => {
  test.beforeEach(async ({ page }) => {
    await page.route('**/api/projects/1', (route) =>
      route.fulfill({
        json: {
          id: 1,
          name: 'Abonos del Cibao',
          role: 'admin',
          permissions: ['members.manage'],
        },
      }),
    );
    await page.route('**/api/projects/2', (route) =>
      route.fulfill({
        json: { id: 2, name: 'Agroquímicos Norte', role: 'viewer', permissions: [] },
      }),
    );
  });

  test('opens the last used project after signing in', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user(2) }));

    await page.goto('/');

    await expect(page).toHaveURL(/\/projects\/2$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Agroquímicos Norte');
    await expect(page.getByRole('combobox', { name: 'Project' })).toHaveValue('2');
  });

  test('switches project from the top bar without keeping the old one', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user(1) }));
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Abonos del Cibao');
    await expect(page.getByRole('link', { name: 'Members' })).toBeVisible();

    await page.getByRole('combobox', { name: 'Project' }).selectOption('2');

    await expect(page).toHaveURL(/\/projects\/2$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Agroquímicos Norte');
    // Viewer in the second project: nothing of the first one's admin options remains.
    await expect(page.getByRole('link', { name: 'Members' })).toHaveCount(0);
  });

  test('always shows the name of the only project and keeps it on other screens', async ({
    page,
  }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user(1, [both[0]]) }));
    await page.goto('/profile');

    await expect(page.getByRole('banner').getByText('Abonos del Cibao')).toBeVisible();
  });
});
