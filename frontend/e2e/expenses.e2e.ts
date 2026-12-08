import { expect, test } from '@playwright/test';

/** An operator records a general expense as a draft and confirms it, against a stubbed API (ATB-5.8). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

interface Saved {
  id: number;
  number: string | null;
  status: string;
  description: string;
  editable: boolean;
  [key: string]: unknown;
}

test.describe('expenses', () => {
  test('an operator saves a draft and confirms it, which gives it its number', async ({ page }) => {
    const list: Saved[] = [];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['expenses.view', 'expenses.create', 'expenses.update'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/expense-categories', (route) =>
      route.fulfill({ json: [{ id: 1, name: 'Rent' }] }),
    );
    await page.route(/\/api\/projects\/4\/suppliers(\?.*)?$/, (route) =>
      route.fulfill({
        json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 100, total: 0 } },
      }),
    );
    await page.route('**/api/projects/4/expenses/1/confirm', (route) => {
      list[0] = { ...list[0], status: 'confirmed', number: 'EXP-000001', editable: false };
      return route.fulfill({ json: list[0] });
    });
    await page.route(/\/api\/projects\/4\/expenses(\?.*)?$/, async (route) => {
      if (route.request().method() === 'POST') {
        const body = route.request().postDataJSON() as Record<string, unknown>;
        const created: Saved = {
          ...(body as object),
          id: 1,
          number: null,
          status: 'draft',
          description: String(body['description']),
          category: { id: 1, name: 'Rent' },
          supplier: null,
          exchange_rate: '1.000000',
          amount: '15000.00',
          amount_dop: '15000.00',
          due_date: null,
          editable: true,
        };
        list.push(created);
        return route.fulfill({ status: 201, json: created });
      }
      return route.fulfill({
        json: {
          data: list,
          meta: { current_page: 1, last_page: 1, per_page: 25, total: list.length },
        },
      });
    });

    await page.goto('/projects/4/expenses');
    await expect(page.getByText('There are no expenses yet.')).toBeVisible();

    await page.getByRole('link', { name: 'Add expense' }).click();
    await expect(page.getByRole('heading', { name: 'New expense' })).toBeVisible();
    await page.getByLabel('Category', { exact: true }).selectOption({ label: 'Rent' });
    await page.getByLabel('Description', { exact: true }).fill('December rent');
    await page.getByLabel('Amount', { exact: true }).fill('15000');
    await page.getByRole('button', { name: 'Save draft' }).click();

    await expect(page.getByRole('rowheader', { name: 'December rent' })).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Draft' })).toBeVisible();

    await page.getByRole('button', { name: 'Confirm December rent' }).click();
    await expect(page.getByText('EXP-000001')).toBeVisible();
    await expect(page.getByRole('cell', { name: 'Confirmed' })).toBeVisible();
    await expect(page.getByRole('button', { name: /^Confirm/ })).toHaveCount(0);
  });
});
