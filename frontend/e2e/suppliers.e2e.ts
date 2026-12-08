import { expect, test } from '@playwright/test';

/** Registering a supplier against a stubbed API (ATB-4.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};

const saved = {
  id: 1,
  document_type: 'rnc',
  document_number: '131234569',
  name: 'Agro Sur',
  contact_name: null,
  phone: null,
  email: null,
  currency: 'DOP',
  credit_days: 30,
  lead_time_days: null,
  active: true,
};

test.describe('suppliers', () => {
  test('an operator registers a supplier and sees it listed; a bad RNC is refused', async ({
    page,
  }) => {
    const list: (typeof saved)[] = [];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['suppliers.view', 'suppliers.create', 'suppliers.update'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route(/\/api\/projects\/4\/suppliers(\?.*)?$/, async (route) => {
      if (route.request().method() === 'POST') {
        const body = route.request().postDataJSON() as typeof saved;
        if (body.document_number.replace(/\D/g, '') !== '131234569') {
          return route.fulfill({
            status: 422,
            json: { errors: { document_number: ['The RNC is not valid.'] } },
          });
        }
        list.push({ ...saved, ...body });
        return route.fulfill({ status: 201, json: saved });
      }
      return route.fulfill({
        json: {
          data: list,
          meta: { current_page: 1, last_page: 1, per_page: 25, total: list.length },
        },
      });
    });

    await page.goto('/projects/4/suppliers');
    await expect(page.getByText('There are no suppliers yet.')).toBeVisible();
    await expect(page.getByRole('button', { name: /^Delete/ })).toHaveCount(0);

    await page.getByRole('link', { name: 'Add supplier' }).click();
    await page.getByLabel('Cédula or RNC', { exact: true }).fill('131234560');
    await page.getByLabel('Name', { exact: true }).fill('Agro Sur');
    await page.getByRole('button', { name: 'Save supplier' }).click();
    await expect(page.getByText('The RNC is not valid.')).toBeVisible();

    await page.getByLabel('Cédula or RNC', { exact: true }).fill('1-31-23456-9');
    await page.getByLabel('Credit days').fill('30');
    await page.getByRole('button', { name: 'Save supplier' }).click();

    await expect(page.getByRole('rowheader', { name: 'Agro Sur' })).toBeVisible();
    await expect(page.getByRole('cell', { name: /RNC 1-31-23456-9/ })).toBeVisible();
  });
});
