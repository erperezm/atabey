import { expect, test } from '@playwright/test';

/** The seller sends the invoice to a printer and makes it their default (ATB-13.16). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

test.describe('print the invoice on a printer', () => {
  test('picks a printer, sends the invoice and keeps it as the default', async ({ page }) => {
    const posted: unknown[] = [];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['sales.view', 'sales.create'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-09', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/sales/5/deliveries', (route) =>
      route.fulfill({ json: [] }),
    );
    await page.route('**/api/projects/4/printers', (route) =>
      route.fulfill({
        json: [
          { id: 1, alias: 'Counter', format: 'ticket', online: true, is_default: false },
          { id: 2, alias: 'Office', format: 'letter', online: false, is_default: false },
        ],
      }),
    );
    await page.route('**/api/projects/4/printers/default', (route) => {
      posted.push(route.request().postDataJSON());
      return route.fulfill({ json: { print_agent_id: 2 } });
    });
    await page.route('**/api/projects/4/sales/5/print-jobs', (route) => {
      if (route.request().method() === 'GET') {
        return route.fulfill({ json: [] });
      }
      posted.push(route.request().postDataJSON());
      return route.fulfill({
        status: 201,
        json: { id: 9, print_agent_id: 2, status: 'pending' },
      });
    });
    await page.route('**/api/projects/4/sales/5', (route) =>
      route.fulfill({
        json: {
          id: 5,
          number: 5,
          reference: 'INV-000005',
          total: '236.00',
          sold_on: '2026-12-09',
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
          lines: [],
        },
      }),
    );

    await page.goto('/projects/4/sales/5/invoice');
    await page.getByLabel('Printer').selectOption('2');
    await page.getByRole('button', { name: 'Make my default' }).click();
    await expect(page.getByText('This is now your default printer.')).toBeVisible();

    await page.getByRole('button', { name: 'Send to printer' }).click();
    await expect(page.getByText('Sent to the printer.')).toBeVisible();
    expect(posted).toEqual([{ print_agent_id: 2 }, { print_agent_id: 2 }]);
  });
});
