import { expect, test } from '@playwright/test';

/** An operator records a purchase with two lines against a stubbed API (ATB-5.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};
const unit = { id: 1, name: 'Bottle', symbol: 'btl' };
const products = [
  {
    id: 5,
    code: 'FUN-001',
    name: 'Copper fungicide',
    unit,
    tracks_expiry: true,
    active: true,
    packagings: [{ id: 3, name: 'Box of 10', factor: '10.000', sale_price: null }],
  },
  {
    id: 6,
    code: 'SOA-001',
    name: 'Soap',
    unit,
    tracks_expiry: false,
    active: true,
    packagings: [],
  },
];

test.describe('purchases', () => {
  test('records a purchase with two lines going to different warehouses', async ({ page }) => {
    let sent: { lines: Record<string, unknown>[]; expenses: Record<string, unknown>[] } | null =
      null;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['purchases.view', 'purchases.create', 'purchases.update'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/suppliers?**', (route) =>
      route.fulfill({
        json: {
          data: [{ id: 7, name: 'Agro Import SRL' }],
          meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 },
        },
      }),
    );
    await page.route('**/api/projects/4/products?**', (route) =>
      route.fulfill({
        json: { data: products, meta: { current_page: 1, last_page: 1, per_page: 100, total: 2 } },
      }),
    );
    await page.route('**/api/projects/4/products/*', (route) => {
      const id = Number(route.request().url().split('/').pop());
      return route.fulfill({ json: products.find((p) => p.id === id) });
    });
    await page.route('**/api/projects/4/warehouses', (route) =>
      route.fulfill({
        json: [
          {
            id: 1,
            name: 'Main warehouse',
            description: null,
            is_default: true,
            active: true,
            is_mine: true,
          },
          {
            id: 2,
            name: 'Annex',
            description: null,
            is_default: false,
            active: true,
            is_mine: false,
          },
        ],
      }),
    );
    await page.route('**/api/projects/4/locations', (route) =>
      route.fulfill({
        json: [
          {
            id: 10,
            warehouse_id: 1,
            name: 'General',
            description: null,
            is_default: true,
            active: true,
          },
          {
            id: 20,
            warehouse_id: 2,
            name: 'General',
            description: null,
            is_default: true,
            active: true,
          },
        ],
      }),
    );
    await page.route('**/api/projects/4/expense-categories', (route) =>
      route.fulfill({ json: [{ id: 1, name: 'Freight' }] }),
    );
    await page.route('**/api/projects/4/purchases?**', (route) =>
      route.fulfill({
        json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } },
      }),
    );
    await page.route('**/api/projects/4/purchases', (route) => {
      sent = route.request().postDataJSON();
      return route.fulfill({ status: 201, json: { id: 1 } });
    });

    await page.goto('/projects/4/purchases/new');
    await page.getByLabel('Supplier', { exact: true }).selectOption({ label: 'Agro Import SRL' });
    await page.getByLabel('Supplier invoice number').fill('A-1001');

    await page.locator('#product-0').selectOption({ label: 'FUN-001 · Copper fungicide' });
    await page.locator('#packaging-0').selectOption({ label: 'Box of 10 (×10.000)' });
    await page.locator('#quantity-0').fill('20');
    await page.locator('#cost-0').fill('150.5');
    await page.locator('#expiry-0').fill('2027-12-01');
    await expect(page.getByText('Line total: DOP 3010.00')).toBeVisible();

    await page.getByRole('button', { name: 'Add a line' }).click();
    await page.locator('#product-1').selectOption({ label: 'SOA-001 · Soap' });
    await page.locator('#quantity-1').fill('5');
    await page.locator('#cost-1').fill('12');
    await page.locator('#location-1').selectOption({ label: 'Annex / General' });
    await expect(page.getByText('Total: DOP 3070.00')).toBeVisible();

    await page.getByRole('button', { name: 'Add expense' }).click();
    await page.locator('#etype-0').selectOption({ label: 'Freight' });
    await page.locator('#edescription-0').fill('Sea freight');
    await page.locator('#eamount-0').fill('12500');
    await expect(page.getByText('Expenses in pesos: RD$ 12500.00')).toBeVisible();
    await page.locator('#method').selectOption({ label: 'Weight' });

    await page.getByRole('button', { name: 'Save draft' }).click();
    await expect(page).toHaveURL(/\/projects\/4\/purchases$/);

    expect(sent!.lines).toHaveLength(2);
    expect(sent!.lines[0]).toMatchObject({ product_id: 5, packaging_id: 3, location_id: 10 });
    expect(sent!).toMatchObject({ proration_method: 'weight' });
    expect(sent!.expenses).toEqual([
      {
        expense_category_id: 1,
        description: 'Sea freight',
        supplier_id: null,
        currency: 'DOP',
        amount: 12500,
      },
    ]);
    expect(sent!.lines[1]).toMatchObject({ product_id: 6, packaging_id: null, location_id: 20 });
  });

  test('confirms a saved draft so the goods enter inventory', async ({ page }) => {
    let confirmed = false;
    const draft = {
      id: 9,
      number: null,
      status: 'draft',
      purchase_date: '2026-12-05',
      supplier: { id: 7, name: 'Agro Import SRL' },
      supplier_invoice: 'A-1001',
      kind: 'batch',
      payment_terms: 'cash',
      due_date: null,
      origin: null,
      currency: 'DOP',
      exchange_rate: '1.000000',
      rate_overridden: false,
      proration_method: 'quantity',
      line_count: 1,
      total: '60.00',
      total_dop: '60.00',
      expenses_total_dop: '0.00',
      created_by: { id: 1, name: 'Ana' },
      confirmed_at: null,
      editable: true,
      lines: [
        {
          id: 31,
          product: { id: 6, code: 'SOA-001', name: 'Soap', unit: 'Bottle' },
          packaging: null,
          quantity: '5.000',
          unit_cost: '12.0000',
          line_total: '60.00',
          line_total_dop: '60.00',
          batch_number: null,
          expiry_date: null,
          location: { id: 10, name: 'General' },
          warehouse: { id: 1, name: 'Main warehouse' },
          proration_percent: null,
          base_quantity: '5.000',
          share: '100.00',
          allocated_dop: '0.00',
          original_unit_cost_dop: '12.0000',
          final_unit_cost_dop: '12.0000',
          suggested_price: null,
          expected_margin: null,
          batch_id: null,
        },
      ],
      expenses: [],
    };
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['purchases.view', 'purchases.create', 'purchases.update'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/suppliers?**', (route) =>
      route.fulfill({
        json: {
          data: [{ id: 7, name: 'Agro Import SRL' }],
          meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 },
        },
      }),
    );
    await page.route('**/api/projects/4/products?**', (route) =>
      route.fulfill({
        json: { data: products, meta: { current_page: 1, last_page: 1, per_page: 100, total: 2 } },
      }),
    );
    await page.route('**/api/projects/4/products/*', (route) =>
      route.fulfill({ json: products[1] }),
    );
    await page.route('**/api/projects/4/warehouses', (route) =>
      route.fulfill({
        json: [
          {
            id: 1,
            name: 'Main warehouse',
            description: null,
            is_default: true,
            active: true,
            is_mine: true,
          },
        ],
      }),
    );
    await page.route('**/api/projects/4/locations', (route) =>
      route.fulfill({
        json: [
          {
            id: 10,
            warehouse_id: 1,
            name: 'General',
            description: null,
            is_default: true,
            active: true,
          },
        ],
      }),
    );
    await page.route('**/api/projects/4/expense-categories', (route) =>
      route.fulfill({ json: [] }),
    );
    await page.route('**/api/projects/4/purchases?**', (route) =>
      route.fulfill({
        json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } },
      }),
    );
    await page.route('**/api/projects/4/purchases/9/confirm', (route) => {
      confirmed = true;
      return route.fulfill({ json: { ...draft, status: 'confirmed', number: 'PUR-000001' } });
    });
    await page.route('**/api/projects/4/purchases/9', (route) => route.fulfill({ json: draft }));

    await page.goto('/projects/4/purchases/9');
    await expect(page.locator('#quantity-0')).toHaveValue('5');
    await page.getByRole('button', { name: 'Confirm purchase' }).click();

    await expect(page).toHaveURL(/\/projects\/4\/purchases$/);
    expect(confirmed).toBe(true);
  });
});
