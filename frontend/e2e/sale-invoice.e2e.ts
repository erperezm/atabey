import { expect, test } from '@playwright/test';

/** A processed invoice is laid out for an 80 mm ticket or a letter page (ATB-13.7). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

test.describe('invoice document', () => {
  test('shows the invoice and switches between ticket and letter', async ({ page }) => {
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: { id: 4, name: 'Cibao', role: 'operator', permissions: ['sales.view'] },
      }),
    );
    await page.route('**/api/projects/4/sales/5/deliveries', (route) =>
      route.fulfill({
        json: [
          {
            id: 1,
            channel: 'email',
            recipient: 'ana@example.com',
            status: 'failed',
            attempts: 4,
            error: 'Mailbox full',
            sent_at: null,
            created_at: '2026-12-08T10:00:00Z',
          },
        ],
      }),
    );
    await page.route('**/api/projects/4/sales/5', (route) =>
      route.fulfill({
        json: {
          id: 5,
          number: 5,
          reference: 'INV-000005',
          total: '236.00',
          sold_on: '2026-12-08',
          payment_type: 'cash',
          due_date: null,
          customer: null,
          customer_document: null,
          seller: { id: 1, name: 'Ana' },
          issuer: { name: 'Cibao Agro', tax_id: '131234569', address: 'Calle 1, Santiago' },
          voided: null,
          subtotal: '200.00',
          discount_total: '0.00',
          itbis_total: '36.00',
          lines: [
            {
              id: 1,
              product: { id: 1, code: 'P-1', name: 'Fungicide' },
              packaging: null,
              quantity: '2.000',
              unit_price: '100.0000',
              discount_percent: '0.00',
              itbis_rate: '18.00',
              discount_amount: '0.00',
              net_amount: '200.00',
              itbis_amount: '36.00',
              total: '236.00',
            },
          ],
        },
      }),
    );

    await page.goto('/projects/4/sales/5/invoice');
    await expect(page.getByRole('heading', { name: 'Cibao Agro' })).toBeVisible();
    // What happened when it was sent to the customer shows under the invoice.
    await expect(page.getByText('ana@example.com')).toBeVisible();
    await expect(page.getByText('Mailbox full')).toBeVisible();
    await expect(page.getByText('RNC 131234569')).toBeVisible();
    await expect(page.getByRole('row', { name: /Fungicide/ })).toContainText('236.00');
    await expect(page.locator('.invoice')).toHaveClass(/ticket/);

    await page.getByRole('button', { name: 'Letter page' }).click();
    await expect(page.locator('.invoice')).toHaveClass(/letter/);
  });
});
