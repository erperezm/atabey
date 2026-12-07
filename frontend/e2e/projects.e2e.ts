import { expect, test } from '@playwright/test';

/** Project management for the platform admin against a stubbed API (ATB-2.1). */
const admin = {
  id: 1,
  name: 'Ernie',
  email: 'ernie@example.com',
  language: null,
  is_platform_admin: true,
  last_project_id: null,
  projects: [],
};

const cibao = {
  id: 5,
  name: 'Abonos del Cibao',
  description: null,
  tax_id: '101000001',
  address: null,
  base_currency: 'DOP',
  archived: false,
  members_count: 2,
};

test.describe('projects (platform admin)', () => {
  test('lists projects and creates a new one', async ({ page }) => {
    let created: unknown;
    await page.route('**/api/user', (route) => route.fulfill({ json: admin }));
    await page.route('**/api/admin/projects', (route) => {
      if (route.request().method() === 'POST') {
        created = route.request().postDataJSON();
        return route.fulfill({ status: 201, json: cibao });
      }
      return route.fulfill({ json: [cibao] });
    });

    await page.goto('/admin/projects');
    await expect(page.getByRole('rowheader', { name: 'Abonos del Cibao' })).toBeVisible();

    await page.getByRole('link', { name: 'New project' }).click();
    await expect(page.getByRole('heading', { name: 'New project' })).toBeVisible();
    await page.getByLabel('Name').fill('Agroquímicos Norte');
    await page.getByLabel('RNC or cédula').fill('101-00000-2');
    await page.getByLabel('Base currency').selectOption('USD');
    await page.getByRole('button', { name: 'Save project' }).click();

    await expect(page).toHaveURL(/\/admin\/projects$/);
    expect(created).toEqual({
      name: 'Agroquímicos Norte',
      description: null,
      tax_id: '101-00000-2',
      address: null,
      base_currency: 'USD',
    });
  });

  test('archives a project', async ({ page }) => {
    let archived = false;
    await page.route('**/api/user', (route) => route.fulfill({ json: admin }));
    await page.route('**/api/admin/projects', (route) =>
      route.fulfill({ json: archived ? [] : [cibao] }),
    );
    await page.route('**/api/admin/projects/5/archive', (route) => {
      archived = true;
      return route.fulfill({ json: { ...cibao, archived: true } });
    });

    await page.goto('/admin/projects');
    await page.getByRole('button', { name: 'Archive' }).click();

    await expect(page.getByText('There are no projects yet.')).toBeVisible();
  });

  test('keeps everyone else out', async ({ page }) => {
    await page.route('**/api/user', (route) =>
      route.fulfill({ json: { ...admin, is_platform_admin: false } }),
    );

    await page.goto('/admin/projects');

    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Atabey Project Manager');
  });
});
