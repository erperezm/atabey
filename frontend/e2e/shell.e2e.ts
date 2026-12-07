import { expect, test } from '@playwright/test';

const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: null,
  projects: [],
};

test.describe('application shell', () => {
  // The shell is for signed-in users: the API says who is signed in.
  test.beforeEach(async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
  });

  test('shows the home screen in English by default', async ({ page }) => {
    await page.goto('/');

    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Atabey Project Manager');
    await expect(page.getByText('Welcome.')).toBeVisible();
  });

  test('switches to Spanish without reloading and remembers the choice', async ({ page }) => {
    await page.goto('/');
    await page.evaluate(() => ((window as unknown as { marker: string }).marker = 'same-page'));

    await page.getByRole('button', { name: 'ES' }).click();

    await expect(page.getByText('Bienvenido.')).toBeVisible();
    expect(await page.evaluate(() => (window as unknown as { marker: string }).marker)).toBe(
      'same-page',
    );

    await page.reload();
    await expect(page.getByText('Bienvenido.')).toBeVisible();
  });

  test('has a side menu that opens and closes on narrow screens', async ({ page, isMobile }) => {
    test.skip(!isMobile, 'The menu is always visible on wide screens');
    await page.goto('/');
    const menu = page.getByRole('navigation', { name: 'Main' });

    await expect(menu).not.toBeInViewport();
    await page.getByRole('button', { name: 'Toggle menu' }).click();
    await expect(menu).toBeInViewport();

    await menu.getByRole('link', { name: 'Home' }).click();
    await expect(menu).not.toBeInViewport();
  });

  test('keeps the side menu visible on wide screens', async ({ page, isMobile }) => {
    test.skip(isMobile, 'Wide screens only');
    await page.goto('/');

    await expect(page.getByRole('navigation', { name: 'Main' })).toBeInViewport();
    await expect(page.getByRole('button', { name: 'Toggle menu' })).toBeHidden();
  });
});
