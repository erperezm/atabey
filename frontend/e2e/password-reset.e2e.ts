import { expect, test } from '@playwright/test';

/** The "forgot your password" journey against a stubbed API. */
test.describe('password reset', () => {
  test.beforeEach(async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ status: 401, json: {} }));
    await page.route('**/sanctum/csrf-cookie', (route) => route.fulfill({ status: 204 }));
  });

  test('asks for the link from the sign-in screen', async ({ page }) => {
    let body: unknown;
    await page.route('**/api/forgot-password', (route) => {
      body = route.request().postDataJSON();
      return route.fulfill({ status: 204 });
    });
    await page.goto('/login');

    await page.getByRole('link', { name: 'Forgot your password?' }).click();
    await expect(page.getByRole('heading', { name: 'Forgot your password?' })).toBeVisible();
    await page.getByLabel('Email').fill('ana@example.com');
    await page.getByRole('button', { name: 'Send the link' }).click();

    await expect(page.getByRole('status')).toContainText('on its way');
    expect(body).toEqual({ email: 'ana@example.com' });
  });

  test('chooses a new password from the emailed link and goes to sign in', async ({ page }) => {
    let body: unknown;
    await page.route('**/api/reset-password', (route) => {
      body = route.request().postDataJSON();
      return route.fulfill({ status: 204 });
    });
    await page.goto('/reset-password?token=t0k&email=ana%40example.com');

    await page.getByLabel('New password', { exact: true }).fill('new-password-2');
    await page.getByLabel('Repeat the new password').fill('new-password-2');
    await page.getByRole('button', { name: 'Save the new password' }).click();

    await expect(page).toHaveURL(/\/login$/);
    expect(body).toEqual({
      token: 't0k',
      email: 'ana@example.com',
      password: 'new-password-2',
      password_confirmation: 'new-password-2',
    });
  });

  test('shows the server message when the link has expired', async ({ page }) => {
    await page.route('**/api/reset-password', (route) =>
      route.fulfill({
        status: 422,
        json: { errors: { email: ['This password reset link is invalid or has expired.'] } },
      }),
    );
    await page.goto('/reset-password?token=old&email=ana%40example.com');

    await page.getByLabel('New password', { exact: true }).fill('new-password-2');
    await page.getByLabel('Repeat the new password').fill('new-password-2');
    await page.getByRole('button', { name: 'Save the new password' }).click();

    await expect(page.getByRole('alert')).toContainText('invalid or has expired');
  });
});
