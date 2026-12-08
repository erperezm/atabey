import { expect, test } from '@playwright/test';

/** An operator collects from a customer: one invoice in full and part of another (ATB-11.2). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};
const invoice = (id: number, balance: string) => ({
  id,
  invoice: `INV-00000${id}`,
  customer: { id: 2, name: 'Colmado Rosa' },
  issued_on: '2026-12-01',
  due_date: '2027-01-01',
  total: balance,
  amount_paid: '0.00',
  balance,
  status: 'open',
  overdue: false,
  days_overdue: 0,
});
const pageOf = (data: unknown[]) => ({
  data,
  meta: { current_page: 1, last_page: 1, per_page: 100, total: data.length },
});

test.describe('customer payment', () => {
  test('applies one collection to two invoices', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['customer_payments.view', 'customer_payments.create', 'receivables.view'],
        },
      }),
    );
    await page.route('**/api/projects/4/customers?**', (route) =>
      route.fulfill({ json: pageOf([{ id: 2, name: 'Colmado Rosa', active: true }]) }),
    );
    await page.route('**/api/projects/4/receivables?**', (route) =>
      route.fulfill({ json: pageOf([invoice(1, '3000.00'), invoice(2, '500.00')]) }),
    );
    await page.route('**/api/projects/4/customer-payments?**', (route) =>
      route.fulfill({ json: pageOf([]) }),
    );
    await page.route('**/api/projects/4/customer-payments', (route) => {
      sent = route.request().postDataJSON();
      return route.fulfill({ status: 201, json: { id: 7, number: 'PAY-000001' } });
    });
    await page.route('**/api/projects/4/customer-payments/7', (route) =>
      route.fulfill({
        json: {
          id: 7,
          number: 'PAY-000001',
          customer: { id: 2, name: 'Colmado Rosa' },
          paid_on: '2026-12-08',
          method: 'cash',
          reference: null,
          amount: '3200.00',
          note: null,
          created_by: { id: 1, name: 'Ana' },
          voided: null,
          allocations: [],
        },
      }),
    );

    await page.goto('/projects/4/customer-payments/new');
    await page.getByLabel('Customer').selectOption({ label: 'Colmado Rosa' });
    await page
      .getByRole('row', { name: /INV-000001/ })
      .getByRole('button', { name: 'Pay in full' })
      .click();
    await page.getByLabel(/INV-000002/).fill('200');
    await expect(page.getByText('RD$ 3200.00')).toBeVisible();
    await page.getByRole('button', { name: 'Record collection' }).click();

    await expect
      .poll(() => sent)
      .toMatchObject({
        customer_id: 2,
        allocations: [
          { sale_id: 1, amount: '3000.00' },
          { sale_id: 2, amount: '200' },
        ],
      });
    await expect(page).toHaveURL(/customer-payments\/7\/receipt$/);
  });
});
