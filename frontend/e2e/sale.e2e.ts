import { expect, test } from '@playwright/test';

/** A seller builds an invoice by tapping product cards and processes it (ATB-13.1 to 13.6). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};
const product = (id: number, name: string, categoryId: number, category: string) => ({
  id,
  code: `P-${id}`,
  name,
  category: { id: categoryId, name: category },
  unit: { id: 1, name: 'Bottle', symbol: 'btl' },
  weight_per_unit: null,
  itbis_applies: true,
  tracks_expiry: false,
  min_stock: '0',
  profit_percent: null,
  sale_price: '100.0000',
  active: true,
  photo: null,
});
const quantityPriced = (quantity: number) => ({
  lines: [
    {
      unit_price: '100.0000',
      discount: '0.00',
      net: `${quantity * 100}.00`,
      itbis: `${quantity * 18}.00`,
      total: `${quantity * 118}.00`,
    },
  ],
  subtotal: `${quantity * 100}.00`,
  discount_total: '0.00',
  itbis_total: `${quantity * 18}.00`,
  total: `${quantity * 118}.00`,
});

test.describe('touch invoicing', () => {
  test('taps cards, searches and processes a cash sale', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: { id: 4, name: 'Cibao', role: 'operator', permissions: ['sales.create'] },
      }),
    );
    await page.route('**/api/projects/4/products?**', (route) =>
      route.fulfill({
        json: {
          data: [
            {
              ...product(1, 'Fungicide', 1, 'Chemicals'),
              packagings: [{ id: 9, name: 'Box of 10', factor: '10.000', sale_price: null }],
            },
            product(2, 'Compost', 2, 'Organic'),
            product(3, 'Herbicide', 1, 'Chemicals'),
          ],
          meta: { current_page: 1, last_page: 1, per_page: 100, total: 3 },
        },
      }),
    );
    await page.route('**/api/projects/4/customers?**', (route) =>
      route.fulfill({
        json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } },
      }),
    );
    await page.route('**/api/projects/4/sales/preview', (route) => {
      const body = route.request().postDataJSON() as { lines: { quantity: string }[] };
      return route.fulfill({ json: quantityPriced(Number(body.lines[0].quantity)) });
    });
    await page.route('**/api/projects/4/sales', (route) => {
      sent = route.request().postDataJSON();
      return route.fulfill({
        status: 201,
        json: { id: 1, number: 1, reference: 'INV-000001', total: '236.00' },
      });
    });

    await page.goto('/projects/4/sales/new');
    await expect(page.locator('.card')).toHaveCount(3);

    // A search narrows the grid; the first tap brings the whole grid back.
    await page.getByLabel('Search products').fill('compost');
    await expect(page.locator('.card')).toHaveCount(1);
    await page.getByRole('button', { name: /Compost/ }).click();
    await expect(page.locator('.card')).toHaveCount(3);

    // Each tap on a card adds one unit.
    await page.getByRole('button', { name: /Fungicide/ }).click();
    await page.getByRole('button', { name: /Fungicide/ }).click();
    await expect(page.getByLabel('Quantity of Fungicide').first()).toHaveValue('2');

    // A package button sells a whole box.
    await page.getByRole('button', { name: /Box of 10/ }).click();

    await page.getByRole('button', { name: 'Process' }).click();
    await expect
      .poll(() => sent)
      .toMatchObject({
        payment_type: 'cash',
        lines: [
          { product_id: 2, quantity: '1' },
          { product_id: 1, packaging_id: null, quantity: '2' },
          { product_id: 1, packaging_id: 9, quantity: '1' },
        ],
      });
  });
});
