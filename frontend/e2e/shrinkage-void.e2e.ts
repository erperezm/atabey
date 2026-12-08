import { expect, test } from '@playwright/test';

/** An operator voids a write-off with a reason and sees it crossed out (ATB-9.1). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'operator' }],
};
const product = { id: 7, code: 'FUN-001', name: 'Copper fungicide', unit: 'Bottle' };
const row = {
  id: 1,
  created_at: '2026-12-08T10:00:00Z',
  batch: { id: 11, batch_number: 'L1', expiry_date: '2027-06-01', product },
  location: { id: 1, name: 'General', warehouse: { id: 1, name: 'Main' } },
  reason: { id: 1, name: 'Expired' },
  quantity: '3.500',
  note: null,
  voided: null as null | { at: string; by: string; reason: string },
  created_by: 'Ana',
};

test.describe('shrinkage void', () => {
  test('voids a write-off with a reason', async ({ page }) => {
    let sent: Record<string, unknown> | null = null;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({
        json: {
          id: 4,
          name: 'Cibao',
          role: 'operator',
          permissions: ['stock.view', 'stock.shrink', 'shrinkage_reasons.view'],
        },
      }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/stock', (route) =>
      route.fulfill({
        json: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } },
      }),
    );
    await page.route('**/api/projects/4/shrinkage-reasons', (route) =>
      route.fulfill({ json: [{ id: 1, name: 'Expired' }] }),
    );
    await page.route('**/api/projects/4/stock/shrinkages?**', (route) =>
      route.fulfill({
        json: { data: [row], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 } },
      }),
    );
    await page.route('**/api/projects/4/stock/shrinkages/1/void', (route) => {
      sent = route.request().postDataJSON();
      row.voided = { at: '2026-12-08T11:00:00Z', by: 'Ana', reason: 'Counted wrong' };
      return route.fulfill({ json: row });
    });

    await page.goto('/projects/4/stock/shrinkage');
    await page.getByRole('button', { name: 'Void', exact: true }).click();
    await page.getByPlaceholder('Reason for voiding').fill('Counted wrong');
    await page.getByRole('button', { name: 'Void write-off' }).click();

    await expect(page.getByText('Voided: Counted wrong')).toBeVisible();
    expect(sent).toEqual({ reason: 'Counted wrong' });
  });
});
