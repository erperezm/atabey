import { expect, test } from '@playwright/test';

/** The admin checks a planilla and imports it, against a stubbed API (ATB-5.10). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test.describe('import the planilla', () => {
  test('the admin checks the file, sees a problem, then imports a clean one', async ({ page }) => {
    let calls = 0;
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({ json: { id: 4, name: 'Cibao', role: 'admin', permissions: [] } }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-08', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/import/planilla', (route) => {
      calls += 1;
      const simulate = route.request().postData()?.includes('name="simulate"\r\n\r\n1');
      if (calls === 1) {
        return route.fulfill({
          json: {
            simulated: true,
            saved: false,
            counts: {},
            problems: [{ sheet: 'Compras', row: 2, message: 'The supplier is unknown.' }],
          },
        });
      }
      return route.fulfill({
        json: {
          simulated: Boolean(simulate),
          saved: !simulate,
          counts: { purchases: { created: 1, existing: 0 } },
          problems: [],
        },
      });
    });

    await page.goto('/projects/4/import');
    await page.setInputFiles('#planilla', {
      name: 'planilla.xlsx',
      mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      buffer: Buffer.from('x'),
    });
    await page.getByRole('button', { name: 'Check the file' }).click();
    await expect(page.getByText('The supplier is unknown.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Import', exact: true })).toBeDisabled();

    await page.getByRole('button', { name: 'Check the file' }).click();
    await expect(page.getByText('The file is fine')).toBeVisible();
    await page.getByRole('button', { name: 'Import', exact: true }).click();
    await expect(page.getByText('The planilla was imported.')).toBeVisible();
  });
});
