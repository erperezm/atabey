import { expect, test } from '@playwright/test';

/** Deactivating users and removing members against a stubbed API (ATB-2.5). */
const admin = {
  id: 1,
  name: 'Root',
  email: 'root@example.com',
  language: null,
  is_platform_admin: true,
  last_project_id: null,
  projects: [],
};

test.describe('users', () => {
  test('the platform admin deactivates and reactivates a user', async ({ page }) => {
    const ana = {
      id: 2,
      name: 'Ana',
      email: 'ana@example.com',
      is_active: true,
      is_platform_admin: false,
      projects_count: 1,
    };
    await page.route('**/api/user', (route) => route.fulfill({ json: admin }));
    await page.route('**/api/admin/users', (route) => route.fulfill({ json: [ana] }));
    await page.route('**/api/admin/users/2/deactivate', (route) => {
      ana.is_active = false;
      return route.fulfill({ json: ana });
    });
    await page.route('**/api/admin/users/2/activate', (route) => {
      ana.is_active = true;
      return route.fulfill({ json: ana });
    });

    await page.goto('/admin/users');
    await expect(page.getByRole('rowheader', { name: 'Ana' })).toBeVisible();

    await page.getByRole('button', { name: 'Deactivate' }).click();
    await expect(page.getByText('Deactivated', { exact: true })).toBeVisible();

    await page.getByRole('button', { name: 'Reactivate' }).click();
    await expect(page.getByText('Deactivated', { exact: true })).toBeHidden();
  });

  test('removing a member needs a second click', async ({ page }) => {
    const members = [
      { user_id: 1, name: 'Ana', email: 'a@x.com', role: 'admin', is_active: true },
      { user_id: 2, name: 'Bea', email: 'b@x.com', role: 'viewer', is_active: true },
    ];
    let deleted = false;
    await page.route('**/api/user', (route) => route.fulfill({ json: admin }));
    await page.route('**/api/projects/4/members', (route) => route.fulfill({ json: members }));
    await page.route('**/api/projects/4/members/2', (route) => {
      deleted = true;
      members.pop();
      return route.fulfill({ status: 204 });
    });

    await page.goto('/projects/4/members');
    await page.getByRole('button', { name: 'Remove Bea' }).click();
    expect(deleted).toBe(false);
    await page.getByRole('button', { name: 'Confirm removal' }).click();

    await expect(page.getByRole('rowheader', { name: 'Bea' })).toBeHidden();
    expect(deleted).toBe(true);
  });
});
