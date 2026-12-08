import { expect, test } from '@playwright/test';

/** An admin corrects a confirmed purchase: opens it, changes the quantity and says why (ATB-9.5). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};
const unit = { id: 1, name: 'Bottle', symbol: 'btl' };
const soap = {
  id: 6,
  code: 'SOA-001',
  name: 'Soap',
  unit,
  tracks_expiry: false,
  active: true,
  packagings: [],
};
const purchase = {
  id: 9,
  number: 'PUR-000001',
  status: 'confirmed',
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
  confirmed_at: '2026-12-05T10:00:00Z',
  voided: null,
  corrected: null as null | { at: string; by: string; reason: string },
  editable: false,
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
      suggested_price: '15.0000',
      expected_margin: '20.00',
      batch_id: 70,
    },
  ],
  expenses: [],
};

test.describe('purchase correction', () => {
  test('corrects a confirmed purchase with a reason', async ({ page }) => {
    let sent: { reason: string; lines: { quantity: number }[] } | null = null;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'admin',
          permissions: ['purchases.view', 'purchases.correct', 'purchases.void'],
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
        json: { data: [soap], meta: { current_page: 1, last_page: 1, per_page: 100, total: 1 } },
      }),
    );
    await page.route('**/api/projects/4/products/*', (route) => route.fulfill({ json: soap }));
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
    await page.route('**/api/projects/4/purchases/9/correct', (route) => {
      sent = route.request().postDataJSON();
      purchase.corrected = { at: '2026-12-08T12:00:00Z', by: 'Ana', reason: 'Wrong quantity' };
      purchase.lines[0].quantity = '8.000';
      return route.fulfill({ json: purchase });
    });
    await page.route('**/api/projects/4/purchases/9', (route) => route.fulfill({ json: purchase }));

    await page.goto('/projects/4/purchases/9');
    await expect(page.locator('#quantity-0')).toBeDisabled();
    await page.getByRole('button', { name: 'Correct this purchase' }).click();
    await page.locator('#quantity-0').fill('8');
    await page.locator('#correct-reason').fill('Wrong quantity');
    await page.getByRole('button', { name: 'Save correction' }).click();

    await expect(page.getByText('Corrected: Wrong quantity')).toBeVisible();
    await expect(page.locator('#quantity-0')).toBeDisabled();
    expect(sent!.reason).toBe('Wrong quantity');
    expect(sent!.lines[0].quantity).toBe(8);
  });
});
