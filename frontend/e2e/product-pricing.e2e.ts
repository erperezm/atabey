import { expect, test } from '@playwright/test';

/** An operator sees the cost, uses the suggested price and sees the profit (ATB-6.1 to 6.3). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};
const product = {
  id: 9,
  code: 'FUN-1',
  name: 'Copper',
  category: { id: 1, name: 'Fungicides' },
  unit: { id: 7, name: 'Bottle', symbol: 'btl' },
  weight_per_unit: null,
  itbis_applies: true,
  tracks_expiry: false,
  min_stock: '0.000',
  profit_percent: null,
  sale_price: null,
  active: true,
  photo: null,
  packagings: [],
  barcodes: [],
};
const settings = {
  profit_method: 'margin',
  profit_percent: '30.00',
  percent_from: 'project',
  itbis_rate: '18.00',
  prices_include_itbis: false,
};

test('suggests a price, applies it and shows the profit', async ({ page }) => {
  let saved: Record<string, unknown> | null = null;
  await page.route('**/api/user', (route) => route.fulfill({ json: user }));
  await page.route('**/api/projects/4', (route) =>
    route.fulfill({
      json: {
        id: 4,
        name: 'Cibao',
        role: 'operator',
        permissions: ['products.view', 'products.update', 'cost.view'],
      },
    }),
  );
  await page.route('**/api/projects/4/exchange-rates/today', (route) =>
    route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
  );
  await page.route('**/api/projects/4/categories', (route) =>
    route.fulfill({ json: [product.category] }),
  );
  await page.route('**/api/projects/4/units', (route) => route.fulfill({ json: [product.unit] }));
  await page.route(/\/api\/projects\/4\/products\/9\/pricing(\?.*)?$/, (route) => {
    const price = new URL(route.request().url()).searchParams.get('price');
    return route.fulfill({
      json: {
        settings,
        cost: { latest: '20.0000', average: '17.5000' },
        suggested: { published: '28.5714', net: '28.5714', itbis: '5.1429', final: '33.7143' },
        price:
          price === null
            ? null
            : {
                published: '28.5714',
                net: '28.5714',
                itbis: '5.1429',
                final: '33.7143',
                profit: { amount: '8.5714', margin: '30.00', markup: '42.86', below_cost: false },
              },
      },
    });
  });
  await page.route(/\/api\/projects\/4\/products\/9$/, (route) => {
    if (route.request().method() === 'PATCH') {
      saved = route.request().postDataJSON();
      return route.fulfill({ json: product });
    }
    return route.fulfill({ json: product });
  });
  await page.route(/\/api\/projects\/4\/products(\?.*)?$/, (route) =>
    route.fulfill({
      json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } },
    }),
  );

  await page.goto('/projects/4/products/9');
  await expect(page.getByText('17.5000')).toBeVisible();
  await page.getByRole('button', { name: 'Use this price' }).click();
  await expect(page.getByLabel('Sale price')).toHaveValue('28.5714');
  await expect(page.getByText('margin 30.00%')).toBeVisible();
  await page.getByRole('button', { name: 'Save product' }).click();

  await expect.poll(() => saved?.['sale_price']).toBe(28.5714);
});
