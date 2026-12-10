import { expect, test } from '@playwright/test';

/** Registering a customer against a stubbed API (ATB-4.2). */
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
  name: string;
  phone: string | null;
  [key: string]: unknown;
}

test.describe('customers', () => {
  test('an operator registers a customer and sees it listed; a bad phone is refused', async ({
    page,
  }) => {
    const list: Saved[] = [];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['customers.view', 'customers.create', 'customers.update'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route(/\/api\/projects\/4\/customers(\?.*)?$/, async (route) => {
      if (route.request().method() === 'POST') {
        const body = route.request().postDataJSON() as Saved;
        if (body.phone && !/^[\s(-]*(809|829|849)/.test(body.phone)) {
          return route.fulfill({
            status: 422,
            json: { errors: { phone: ['The phone number is not valid.'] } },
          });
        }
        // The server keeps phones in the +1809… form.
        const phone = body.phone ? `+1${body.phone.replace(/\D/g, '').slice(-10)}` : null;
        const created = { ...body, id: 1, phone };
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

    await page.goto('/projects/4/customers');
    await expect(page.getByText('There are no customers yet.')).toBeVisible();
    await expect(page.getByRole('button', { name: /^Delete/ })).toHaveCount(0);

    await page.getByRole('link', { name: 'Add customer' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Colmado Sol');
    await page.getByLabel('Phone', { exact: true }).fill('305-555-0100');
    await page.getByRole('button', { name: 'Save customer' }).click();
    await expect(page.getByText('The phone number is not valid.')).toBeVisible();

    await page.getByLabel('Phone', { exact: true }).fill('809-555-0101');
    // Credit is suspended after 30 overdue days unless this customer's own limit says otherwise.
    await expect(page.getByLabel(/^Suspend credit after/)).toHaveValue('30');
    await page.getByLabel(/^Suspend credit after/).fill('45');
    await page.getByRole('button', { name: 'Save customer' }).click();

    await expect(page.getByRole('rowheader', { name: 'Colmado Sol' })).toBeVisible();
    await expect(page.getByRole('cell', { name: '+18095550101' })).toBeVisible();
    expect(list[0].suspend_after_days).toBe(45);
  });
});
