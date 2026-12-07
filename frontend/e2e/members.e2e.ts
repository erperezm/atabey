import { expect, test } from '@playwright/test';

/** Project members and roles against a stubbed API (ATB-2.2). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: null,
  projects: [],
};

const ana = { user_id: 1, name: 'Ana', email: 'ana@example.com', role: 'admin', is_active: true };

test.describe('project members', () => {
  test('adds a new user with a role and changes another role', async ({ page }) => {
    const members = [
      ana,
      { ...ana, user_id: 2, name: 'Bea', email: 'bea@example.com', role: 'viewer' },
    ];
    let added: unknown;
    let changed: unknown;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4/members', (route) => {
      if (route.request().method() === 'POST') {
        added = route.request().postDataJSON();
        members.push({
          ...ana,
          user_id: 3,
          name: 'Carlos',
          email: 'carlos@example.com',
          role: 'operator',
        });
        return route.fulfill({ status: 201, json: members.at(-1) });
      }
      return route.fulfill({ json: members });
    });
    await page.route('**/api/projects/4/members/2', (route) => {
      changed = route.request().postDataJSON();
      members[1].role = 'operator';
      return route.fulfill({ json: members[1] });
    });

    await page.goto('/projects/4/members');
    await expect(page.getByRole('rowheader', { name: 'Bea' })).toBeVisible();

    await page.getByLabel('Role of Bea').selectOption('operator');
    await expect(page.getByText('The role was changed.')).toBeVisible();
    expect(changed).toEqual({ role: 'operator' });

    await page.getByLabel('Email', { exact: true }).fill('carlos@example.com');
    await page.getByLabel('Name (new users only)').fill('Carlos');
    await page.getByLabel('First password (new users only)').fill('first-pass-1');
    await page.getByRole('button', { name: 'Add member' }).click();

    await expect(page.getByRole('rowheader', { name: 'Carlos' })).toBeVisible();
    expect(added).toEqual({
      email: 'carlos@example.com',
      role: 'operator',
      name: 'Carlos',
      password: 'first-pass-1',
    });
  });

  test('shows why the server refused', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4/members', (route) =>
      route.request().method() === 'POST'
        ? route.fulfill({
            status: 422,
            json: { errors: { email: ['That user is already a member of this project.'] } },
          })
        : route.fulfill({ json: [ana] }),
    );

    await page.goto('/projects/4/members');
    await page.getByLabel('Email', { exact: true }).fill('ana@example.com');
    await page.getByRole('button', { name: 'Add member' }).click();

    await expect(page.getByRole('alert')).toContainText('already a member');
  });
});
