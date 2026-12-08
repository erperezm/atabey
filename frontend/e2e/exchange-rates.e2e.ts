import { expect, test } from '@playwright/test';

/** The daily USD rate against a stubbed API (ATB-2.7). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test.describe('exchange rate', () => {
  test('the banner warns until the admin sets today’s rate', async ({ page }) => {
    let rate: string | null = null;
    let sent: unknown;
    const today = () => ({ date: '2026-12-08', rate, missing: rate === null });
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'admin',
          permissions: ['exchange_rate.set', 'members.manage'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: today() }),
    );
    await page.route('**/api/projects/4/exchange-rates/2026-12-08', (route) => {
      sent = route.request().postDataJSON();
      rate = '59.250000';
      return route.fulfill({ json: { today: today() } });
    });
    await page.route('**/api/projects/4/exchange-rates', (route) =>
      route.fulfill({ json: { today: today(), rates: [], changes: [] } }),
    );

    await page.goto('/projects/4');
    await expect(page.getByRole('status')).toContainText('USD exchange rate is missing');

    await page.getByRole('link', { name: 'Set it now' }).click();
    await page.getByLabel('Pesos per US dollar').fill('59.25');
    await page.getByRole('button', { name: 'Set today’s rate'.replace('’', "'") }).click();

    await expect(page.getByText('Rate saved.')).toBeVisible();
    expect(sent).toEqual({ rate: 59.25 });
    await expect(page.getByRole('status')).toBeHidden();
  });

  test('a viewer sees the warning but cannot set the rate', async ({ page }) => {
    await page.route('**/api/user', (route) =>
      route.fulfill({
        json: { ...user, projects: [{ id: 4, name: 'Cibao', role: 'viewer' }] },
      }),
    );
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({ json: { id: 4, name: 'Cibao', role: 'viewer', permissions: [] } }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: null, missing: true } }),
    );
    await page.route('**/api/projects/4/exchange-rates', (route) =>
      route.fulfill({
        json: {
          today: { date: '2026-12-08', rate: null, missing: true },
          rates: [],
          changes: [],
        },
      }),
    );

    await page.goto('/projects/4/exchange-rates');

    await expect(page.getByRole('status')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Set it now' })).toBeHidden();
    await expect(page.getByLabel('Pesos per US dollar')).toBeHidden();
  });
});
