import { expect, test } from '@playwright/test';

/** An operator pays a supplier: part of one debt and all of another in one payment (ATB-10.2). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};
const debt = (id: number, balance: string) => ({
  id,
  source: { type: 'purchase', id, number: `PUR-00000${id}`, supplier_invoice: null },
  supplier: { id: 1, name: 'Agro Import SRL' },
  issued_on: '2026-12-05',
  due_date: '2027-01-04',
  currency: 'DOP',
  amount: balance,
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

test.describe('supplier payment', () => {
  test('applies one payment to two debts', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['supplier_payments.view', 'supplier_payments.create', 'payables.view'],
        },
      }),
    );
    await page.route('**/api/projects/4/suppliers?**', (route) =>
      route.fulfill({ json: pageOf([{ id: 1, name: 'Agro Import SRL', active: true }]) }),
    );
    await page.route('**/api/projects/4/payables?**', (route) =>
      route.fulfill({ json: pageOf([debt(1, '3000.00'), debt(2, '500.00')]) }),
    );
    await page.route('**/api/projects/4/supplier-payments?**', (route) =>
      route.fulfill({ json: pageOf([]) }),
    );
    await page.route('**/api/projects/4/supplier-payments', (route) => {
      sent = route.request().postDataJSON();
      return route.fulfill({ status: 201, json: { id: 7, number: 'SPY-000001' } });
    });

    await page.goto('/projects/4/supplier-payments/new');
    await page.getByLabel('Supplier').selectOption({ label: 'Agro Import SRL' });
    await page
      .getByRole('row', { name: /PUR-000001/ })
      .getByRole('button', { name: 'Pay in full' })
      .click();
    await page.getByLabel('Amount to pay of PUR-000002').fill('200');
    await expect(page.getByText('DOP 3200.00')).toBeVisible();
    await page.getByRole('button', { name: 'Record payment' }).click();

    await expect
      .poll(() => sent)
      .toMatchObject({
        supplier_id: 1,
        allocations: [
          { payable_id: 1, amount: '3000.00' },
          { payable_id: 2, amount: '200' },
        ],
      });
    await expect(page).toHaveURL(/supplier-payments$/);
  });
});
