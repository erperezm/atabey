import { expect, test } from '@playwright/test';

/** The admin pairs a print agent and sees the one-time code, against a stubbed API (ATB-13.13). */
const user = {
  id: 1,
  name: 'Ana',
  email: 'ana@example.com',
  language: null,
  is_platform_admin: false,
  last_project_id: 4,
  projects: [{ id: 4, name: 'Cibao', role: 'admin' }],
};

test.describe('print agents', () => {
  test('the admin pairs an agent and gets its code once', async ({ page }) => {
    let agents: unknown[] = [];
    await page.route('**/api/user', (route) => route.fulfill({ json: user }));
    await page.route('**/api/projects/4', (route) =>
      route.fulfill({ json: { id: 4, name: 'Cibao', role: 'admin', permissions: [] } }),
    );
    await page.route('**/api/projects/4/exchange-rates/today', (route) =>
      route.fulfill({ json: { date: '2026-12-09', rate: '58', missing: false } }),
    );
    await page.route('**/api/projects/4/print-agents', (route) => {
      if (route.request().method() === 'POST') {
        const agent = {
          id: 1,
          alias: 'Counter',
          format: 'ticket',
          status: 'pending',
          pairing_expires_at: '2026-12-09T15:00:00Z',
          paired_at: null,
          online: false,
          last_seen_at: null,
          revoked_at: null,
        };
        agents = [agent];
        return route.fulfill({ status: 201, json: { ...agent, pairing_code: 'ABCD2345' } });
      }
      return route.fulfill({ json: agents });
    });

    await page.goto('/projects/4/print-agents');
    await expect(page.getByText('No agent is paired yet.')).toBeVisible();

    await page.getByLabel('Name of the agent').first().fill('Counter');
    await page.getByRole('button', { name: 'Pair a new agent' }).click();

    await expect(page.getByText('ABCD2345')).toBeVisible();
    await expect(page.getByText('Waiting for pairing')).toBeVisible();

    await page.getByRole('button', { name: 'Done' }).click();
    await expect(page.getByText('ABCD2345')).toHaveCount(0);
  });
});
