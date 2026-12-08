import { expect, test } from '@playwright/test';

/** An operator receives a container by scanning, against a stubbed API (ATB-5.6). */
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
const box = { id: 3, name: 'Box of 10', factor: '10.000', sale_price: null };
const fungicide = {
  id: 5,
  code: 'FUN-001',
  name: 'Copper fungicide',
  unit,
  tracks_expiry: true,
  active: true,
  packagings: [box],
};
const soap = {
  id: 6,
  code: 'SOA-001',
  name: 'Soap',
  unit,
  tracks_expiry: false,
  active: true,
  packagings: [],
};

const draft = (lines: unknown[]) => ({
  id: 9,
  number: null,
  status: 'draft',
  purchase_date: '2026-12-05',
  supplier: { id: 7, name: 'Agro Import SRL' },
  supplier_invoice: 'A-1001',
  kind: 'container',
  payment_terms: 'cash',
  due_date: null,
  origin: null,
  currency: 'DOP',
  exchange_rate: '1.000000',
  rate_overridden: false,
  proration_method: 'quantity',
  line_count: lines.length,
  total: '0.00',
  total_dop: '0.00',
  expenses_total_dop: '0.00',
  created_by: { id: 1, name: 'Ana' },
  confirmed_at: null,
  editable: true,
  lines,
  expenses: [],
});

test.describe('receiving with a scanner', () => {
  test('counts a container scan by scan, links an unknown code and saves as it goes', async ({
    page,
  }) => {
    const puts: { lines: Record<string, unknown>[] }[] = [];
    let current = draft([]);
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['purchases.view', 'purchases.update', 'products.view', 'products.update'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/products?**', (route) =>
      route.fulfill({
        json: {
          data: [fungicide, soap],
          meta: { current_page: 1, last_page: 1, per_page: 100, total: 2 },
        },
      }),
    );
    await page.route('**/api/projects/4/products/*', (route) => {
      const id = Number(route.request().url().split('/').pop());
      return route.fulfill({ json: id === 5 ? fungicide : soap });
    });
    await page.route('**/api/projects/4/warehouses', (route) =>
      route.fulfill({
        json: [
          { id: 1, name: 'Main', description: null, is_default: true, active: true, is_mine: true },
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
    await page.route('**/api/projects/4/barcode-lookup?**', (route) => {
      const code = new URL(route.request().url()).searchParams.get('code');
      if (code === '7501') return route.fulfill({ json: { product: fungicide, packaging: box } });
      if (code === '9999') return route.fulfill({ json: { product: soap, packaging: null } });
      return route.fulfill({ status: 404, json: { message: 'Not found' } });
    });
    await page.route('**/api/projects/4/products/6/barcodes', (route) =>
      route.fulfill({ status: 201, json: { id: 1, code: '7777', packaging_id: null } }),
    );
    await page.route('**/api/projects/4/purchases/9', (route) => {
      if (route.request().method() === 'PUT') {
        const body = route.request().postDataJSON() as { lines: Record<string, unknown>[] };
        puts.push(body);
        // The server numbers the lines and answers with the draft as it now stands.
        current = draft(
          body.lines.map((line, i) => ({
            ...line,
            id: i + 31,
            product:
              line.product_id === 5
                ? { id: 5, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' }
                : { id: 6, code: 'SOA-001', name: 'Soap', unit: 'Bottle' },
            packaging: line.packaging_id ? { id: 3, name: 'Box of 10', factor: '10.000' } : null,
            quantity: String(line.quantity),
            expected_quantity: null,
            unit_cost: '0.0000',
            location: { id: 10, name: 'General' },
            proration_percent: null,
          })),
        );
      }
      return route.fulfill({ json: current });
    });

    await page.goto('/projects/4/purchases/9/receive');
    await expect(page.locator('#scan')).toBeFocused();

    // Three boxes of the same product: one line, quantity 3.
    for (let i = 0; i < 3; i++) {
      await page.locator('#scan').fill('7501');
      await page.locator('#scan').press('Enter');
      await expect(page.locator('#last-quantity')).toHaveValue(String(i + 1));
    }
    // The last scan can be typed over without leaving the screen.
    await page.locator('#last-quantity').fill('20');
    await page.locator('#last-quantity').press('Tab');
    await expect(page.getByText('Saved on the draft.')).toBeVisible();
    expect(puts.at(-1)!.lines).toHaveLength(1);
    expect(puts.at(-1)!.lines[0]).toMatchObject({ product_id: 5, packaging_id: 3, quantity: 20 });

    // An unknown code is linked to a product and counted; what was scanned stays.
    await page.locator('#scan').fill('7777');
    await page.locator('#scan').press('Enter');
    await expect(page.getByText('Nothing has the code 7777')).toBeVisible();
    await page.locator('#link-product').selectOption({ label: 'SOA-001 · Soap' });
    await page.getByRole('button', { name: 'Link and count' }).click();
    await expect(page.getByRole('row', { name: /SOA-001/ })).toBeVisible();
    await expect(page.getByRole('row', { name: /FUN-001/ })).toBeVisible();
    await expect(page.getByText('Saved on the draft.')).toBeVisible();
    expect(puts.at(-1)!.lines).toHaveLength(2);
  });
});
