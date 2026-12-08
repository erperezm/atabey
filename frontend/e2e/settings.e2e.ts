import { expect, test } from '@playwright/test';

/** Project settings against a stubbed API (ATB-2.6). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: null,
  projects: [],
};

const settings = {
  profit_method: 'margin',
  profit_percent: '30.00',
  itbis_rate: '18.00',
  prices_include_itbis: false,
  proration_method: 'quantity',
  expiry_warning_days: 30,
};

test.describe('project settings', () => {
  test('the admin changes the defaults', async ({ page }) => {
    let sent: unknown;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4/settings', (route) => {
      if (route.request().method() === 'PATCH') {
        sent = route.request().postDataJSON();
        return route.fulfill({ json: { ...settings, profit_method: 'markup' } });
      }
      return route.fulfill({ json: settings });
    });

    await page.goto('/projects/4/settings');
    await expect(page.getByLabel('Profit percentage')).toHaveValue('30');

    await page.getByLabel('Profit method').selectOption('markup');
    await page.getByLabel('Profit percentage').fill('45');
    await page.getByLabel('Displayed prices include ITBIS').check();
    await page.getByRole('button', { name: 'Save settings' }).click();

    await expect(page.getByText('Settings saved.')).toBeVisible();
    expect(sent).toMatchObject({
      profit_method: 'markup',
      profit_percent: 45,
      prices_include_itbis: true,
    });
  });

  test('shows why the server refused', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4/settings', (route) =>
      route.request().method() === 'PATCH'
        ? route.fulfill({
            status: 422,
            json: { errors: { profit_percent: ['The margin must be below 100%.'] } },
          })
        : route.fulfill({ json: settings }),
    );

    await page.goto('/projects/4/settings');
    await page.getByRole('button', { name: 'Save settings' }).click();

    await expect(page.getByRole('alert')).toContainText('below 100%');
  });
});
