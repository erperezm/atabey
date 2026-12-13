import { expect, test } from '@playwright/test';

/** The side menu grouped by sections (ATB-0.18), against a stubbed API. */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

test.describe('side menu', () => {
  test.beforeEach(async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['sales.view', 'sales.create', 'customers.view', 'stock.view'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-13', rate: '58.5', missing: false } }),
    );
    await page.route('**/api/projects/4/stock/expiry', (route) =>
      route.fulfill({ json: { warning_days: 30, expired_count: 0, expiring_count: 0, data: [] } }),
    );
    await page.route('**/api/projects/4/sales**', (route) =>
      route.fulfill({
        json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } },
      }),
    );
  });

  async function openMenu(page: import('@playwright/test').Page, isMobile: boolean) {
    await page.goto('/projects/4');
    if (isMobile) {
      await page.getByRole('button', { name: 'Toggle menu' }).click();
    }
    return page.getByRole('navigation', { name: 'Main' });
  }

  test('shows only the sections the person may use, with the profile at the foot', async ({
    page,
    isMobile,
  }) => {
    const menu = await openMenu(page, isMobile);

    for (const name of ['General', 'Sales', 'Inventory', 'Settings']) {
      await expect(menu.getByRole('button', { name })).toBeVisible();
    }
    for (const name of ['Purchases', 'Accounting', 'Reports', 'Platform']) {
      await expect(menu.getByRole('button', { name })).toHaveCount(0);
    }
    await expect(menu.getByRole('link', { name: 'New sale' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Profile' })).toBeVisible();
    await expect(page.getByText('Today’s USD rate: 58.5'.replace('’', "'"))).toBeVisible();
  });

  test('opens a screen from the menu and highlights it; a folded section stays folded', async ({
    page,
    isMobile,
  }) => {
    const menu = await openMenu(page, isMobile);

    await menu.getByRole('link', { name: 'Sales', exact: true }).click();
    await expect(page).toHaveURL(/\/projects\/4\/sales$/);
    if (isMobile) {
      await page.getByRole('button', { name: 'Toggle menu' }).click();
    }
    await expect(menu.getByRole('link', { name: 'Sales', exact: true })).toHaveAttribute(
      'aria-current',
      'page',
    );

    // The section of the open screen cannot be folded; another one can, and it is remembered.
    await expect(menu.getByRole('button', { name: 'Sales' })).toBeDisabled();
    await menu.getByRole('button', { name: 'Inventory' }).click();
    await expect(menu.getByRole('link', { name: 'Stock', exact: true })).toHaveCount(0);

    await page.reload();
    if (isMobile) {
      await page.getByRole('button', { name: 'Toggle menu' }).click();
    }
    await expect(menu.getByRole('button', { name: 'Inventory' })).toHaveAttribute(
      'aria-expanded',
      'false',
    );
  });

  test('on a wide screen the menu is on the left and shrinks to icons', async ({
    page,
    isMobile,
  }) => {
    test.skip(isMobile, 'Wide screens only');
    const menu = await openMenu(page, false);

    const box = await menu.boundingBox();
    expect(box?.x).toBe(0);
    expect(box?.width).toBeGreaterThan(200);

    await menu.getByRole('button', { name: 'Shrink menu' }).click();
    await expect.poll(async () => (await menu.boundingBox())?.width).toBeLessThan(80);
    await expect(menu.getByRole('link', { name: 'New sale' })).toBeVisible();
  });

  test('on a phone the menu is an overlay that closes after choosing, and nothing scrolls sideways', async ({
    page,
    isMobile,
  }) => {
    test.skip(!isMobile, 'Phones only');
    await page.setViewportSize({ width: 360, height: 740 });
    const menu = await openMenu(page, true);
    await expect(menu).toBeInViewport();

    await menu.getByRole('link', { name: 'Customers' }).click();
    await expect(menu).not.toBeInViewport();
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);
  });
});
