import { expect, test } from '@playwright/test';

/** "My profile" against a stubbed API: the name and language are saved with one PATCH. */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null as string | null,
  is_platform_admin: false,
  last_project_id: null,
  projects: [],
};

test.describe('profile and language', () => {
  test('saves the name and the language, and shows the app in that language', async ({ page }) => {
    let saved: unknown;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/profile', (route) => {
      saved = route.request().postDataJSON();
      return route.fulfill({ json: { ...user, ...(saved as object) } });
    });

    await page.goto('/profile');
    await expect(page.getByRole('heading', { name: 'My profile' })).toBeVisible();
    await expect(page.getByLabel('Email')).toHaveValue('ana@example.com');

    await page.getByLabel('Name').fill('Ana María');
    await page.getByRole('combobox', { name: 'Language' }).selectOption('es');
    await page.getByRole('button', { name: 'Save' }).click();

    await expect(page.getByRole('heading', { name: 'Mi perfil' })).toBeVisible();
    expect(saved).toEqual({ name: 'Ana María', language: 'es' });
  });

  test('opens in the language saved in the profile', async ({ page }) => {
    await page.route('**/api/user', (route) =>
      route.fulfill({ json: { ...user, language: 'es' } }),
    );

    await page.goto('/profile');

    await expect(page.getByRole('heading', { name: 'Mi perfil' })).toBeVisible();
  });
});

test.describe('change password', () => {
  test('sends the current and the new password', async ({ page }) => {
    let body: unknown;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/profile/password', (route) => {
      body = route.request().postDataJSON();
      return route.fulfill({ status: 204 });
    });
    await page.goto('/profile');

    await page.getByLabel('Current password').fill('old-password-1');
    await page.getByLabel('New password', { exact: true }).fill('new-password-2');
    await page.getByLabel('Repeat the new password').fill('new-password-2');
    await page.getByRole('button', { name: 'Change password' }).click();

    await expect(page.getByText('Your password was changed.')).toBeVisible();
    expect(body).toEqual({
      current_password: 'old-password-1',
      password: 'new-password-2',
      password_confirmation: 'new-password-2',
    });
    await expect(page.getByLabel('New password', { exact: true })).toHaveValue('');
  });

  test('shows the server message when the current password is wrong', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/profile/password', (route) =>
      route.fulfill({
        status: 422,
        json: { errors: { current_password: ['The password is incorrect.'] } },
      }),
    );
    await page.goto('/profile');

    await page.getByLabel('Current password').fill('nope-nope-1');
    await page.getByLabel('New password', { exact: true }).fill('new-password-2');
    await page.getByLabel('Repeat the new password').fill('new-password-2');
    await page.getByRole('button', { name: 'Change password' }).click();

    await expect(page.getByRole('alert')).toHaveText('The password is incorrect.');
  });
});
