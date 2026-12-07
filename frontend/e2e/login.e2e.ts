import { expect, test, type Page } from '@playwright/test';

/**
 * Signing in and out against a stubbed API: lockout, deactivation and cookie rules are covered
 * by the Laravel feature tests; here we check what the person sees and which calls the browser
 * makes (CSRF cookie first, then the login).
 */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: null,
  projects: [],
};

/** Stubs the session endpoints; `signedIn` flips on a successful login and off on logout. */
async function stubSession(page: Page, options: { signedIn: boolean; loginStatus?: number }) {
  const state = { signedIn: options.signedIn, calls: [] as string[] };

  await page.route('**/sanctum/csrf-cookie', (route) => {
    state.calls.push('csrf');
    return route.fulfill({ status: 204 });
  });
  await page.route('**/api/user', (route) =>
    state.signedIn
      ? route.fulfill({ json: user })
      : route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } }),
  );
  await page.route('**/api/login', (route) => {
    state.calls.push('login');
    const status = options.loginStatus ?? 200;
    if (status !== 200) {
      return route.fulfill({
        status,
        json: {
          message: 'Bad credentials.',
          errors: { email: ['These credentials do not match.'] },
        },
      });
    }
    state.signedIn = true;
    return route.fulfill({ json: user });
  });
  await page.route('**/api/logout', (route) => {
    state.signedIn = false;
    return route.fulfill({ status: 204 });
  });
  return state;
}

async function fillAndSubmit(page: Page, password = 'secret-password') {
  await page.getByLabel('Email').fill('ana@example.com');
  await page.getByLabel('Password').fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

test.describe('sign in and out', () => {
  test('sends a visitor to the sign-in screen and back after signing in', async ({ page }) => {
    const state = await stubSession(page, { signedIn: false });

    await page.goto('/admin/error-log');
    await expect(page).toHaveURL(/\/login\?returnUrl=%2Fadmin%2Ferror-log$/);
    await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();

    await fillAndSubmit(page);

    // A non-admin cannot see the platform screen, so the guard sends them home.
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Atabey Project Manager');
    expect(state.calls).toEqual(['csrf', 'login']);
  });

  test('shows the server message and clears the password when the details are wrong', async ({
    page,
  }) => {
    await stubSession(page, { signedIn: false, loginStatus: 422 });
    await page.goto('/login');

    await fillAndSubmit(page);

    await expect(page.getByRole('alert')).toHaveText('These credentials do not match.');
    await expect(page.getByLabel('Password')).toHaveValue('');
    await expect(page).toHaveURL(/\/login$/);
  });

  test('signs out and asks for the details again', async ({ page }) => {
    await stubSession(page, { signedIn: true });
    await page.goto('/');
    await expect(page.getByRole('button', { name: 'Sign out' })).toBeVisible();

    await page.getByRole('button', { name: 'Sign out' }).click();

    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();
  });

  test('keeps a signed-in user away from the sign-in screen', async ({ page }) => {
    await stubSession(page, { signedIn: true });

    await page.goto('/login');

    await expect(page).toHaveURL(/\/$/);
  });
});
