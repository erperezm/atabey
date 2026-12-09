import { expect, test } from '@playwright/test';

/** The admin reads the journal and the trial balance, against a stubbed API (ATB-16.7). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};
const cash = { id: 1, code: '1101', name: 'Efectivo en caja', name_en: 'Cash on hand' };

test('the admin reads the journal and the trial balance', async ({ page }) => {
  await page.route('**/api/user', (route) => route.fulfill({ json: user }));
  await page.route('**/api/projects/4', (route) =>
    route.fulfill({
      json: {
        id: 4,
        name: 'Cibao',
        role: 'admin',
        permissions: ['accounts.view', 'accounts.manage'],
      },
    }),
  );
  await page.route('**/api/projects/4/accounts', (route) =>
    route.fulfill({
      json: [{ ...cash, type: 'asset', parent_id: null, is_system: true, active: true }],
    }),
  );
  await page.route('**/api/projects/4/books/journal**', (route) =>
    route.fulfill({
      json: {
        total: 1,
        page: 1,
        per_page: 50,
        data: [
          {
            id: 1,
            entry_date: '2026-12-01',
            description: 'Capital',
            source_type: 'manual',
            is_reversal: false,
            lines: [{ account: cash, debit: '1000.00', credit: '0.00' }],
          },
        ],
      },
    }),
  );
  await page.route('**/api/projects/4/books/trial-balance**', (route) =>
    route.fulfill({
      json: {
        rows: [
          {
            account: cash,
            opening: '0.00',
            debit: '1000.00',
            credit: '0.00',
            debit_balance: '1000.00',
            credit_balance: '0.00',
          },
        ],
        totals: {
          debit: '1000.00',
          credit: '0.00',
          debit_balance: '1000.00',
          credit_balance: '0.00',
        },
        balanced: true,
      },
    }),
  );

  await page.route('**/api/projects/4/books/income-statement**', (route) =>
    route.fulfill({
      json: {
        sections: {
          income: [{ account: cash, amount: '400.00' }],
          cost: [],
          expense: [],
        },
        totals: {
          income: '400.00',
          cost: '0.00',
          gross_profit: '400.00',
          expense: '0.00',
          net_profit: '400.00',
        },
      },
    }),
  );

  await page.route('**/api/projects/4/books/reconciliations', (route) =>
    route.fulfill({
      json: {
        as_of: '2026-12-09',
        matches: true,
        rows: [
          {
            control: 'receivable',
            subledger: '10.00',
            books: '10.00',
            difference: '0.00',
            matches: true,
          },
        ],
      },
    }),
  );

  await page.goto('/projects/4/books');
  await expect(page.getByText('Capital')).toBeVisible();
  await expect(page.getByRole('link', { name: 'Excel' })).toHaveAttribute(
    'href',
    /books\/journal\?format=xlsx/,
  );

  await page.getByRole('tab', { name: 'Trial balance' }).click();
  await expect(page.getByText('Debits and credits match.')).toBeVisible();
  await expect(page.getByRole('link', { name: 'PDF' })).toHaveAttribute(
    'href',
    /books\/trial-balance\?format=pdf/,
  );

  await page.getByRole('tab', { name: 'Income statement' }).click();
  await expect(page.getByText('Net profit')).toBeVisible();
  await expect(page.getByRole('link', { name: 'Excel' })).toHaveAttribute(
    'href',
    /books\/income-statement\?format=xlsx/,
  );

  await page.getByRole('tab', { name: 'Reconciliations' }).click();
  await expect(page.getByText('The books agree with every list.')).toBeVisible();
});
