import { expect, test, type Page } from '@playwright/test';

/**
 * The installer wizard against a stubbed API: the backend behaviour is covered by the Laravel
 * feature tests, here we check what the person sees and which requests the browser sends.
 */
async function stubStatus(page: Page, state: string, installed: string | null = null) {
  await page.route('**/api/install/status', (route) =>
    route.fulfill({
      json: { state, version: '0.2.0', installed_version: installed, token_min_length: 20 },
    }),
  );
}

test.describe('web installer', () => {
  test('explains how to enable the installer when there is no token file', async ({ page }) => {
    await stubStatus(page, 'token_missing');
    await page.goto('/install');

    await expect(page.getByRole('heading', { name: 'The installer is not enabled' })).toBeVisible();
    await expect(page.getByText('install.token')).toBeVisible();
  });

  test('is closed once installed', async ({ page }) => {
    await stubStatus(page, 'locked', '0.2.0');
    await page.goto('/install');

    await expect(page.getByRole('heading', { name: 'The installer is closed' })).toBeVisible();
  });

  test('installs through the whole wizard in Spanish', async ({ page }) => {
    await stubStatus(page, 'ready_to_install');
    let installBody: unknown;
    await page.route('**/api/install/requirements', (route) =>
      route.fulfill({
        json: {
          passes: true,
          checks: [{ key: 'php_version', label: 'PHP >= 8.4.0', ok: true, detail: '8.4.27' }],
        },
      }),
    );
    await page.route('**/api/install/database', (route) =>
      route.fulfill({ json: { server_version: '10.11.0-MariaDB' } }),
    );
    await page.route('**/api/install/scheduler', (route) =>
      route.fulfill({
        json: {
          last_run_at: null,
          healthy: false,
          every_minute: null,
          cron_command: '* * * * * cd /core && php artisan schedule:run',
        },
      }),
    );
    await page.route('**/api/install', async (route) => {
      installBody = route.request().postDataJSON();
      await route.fulfill({ status: 201, json: { version: '0.2.0' } });
    });

    await page.goto('/install');
    await page.getByRole('button', { name: 'ES' }).click();

    await page.getByLabel('Token').fill('a-very-long-secret-token-1');
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByText('PHP >= 8.4.0')).toBeVisible();
    await page.getByRole('button', { name: 'Continuar' }).click();

    await page.getByLabel('Nombre de la base de datos').fill('atabey');
    await page.getByLabel('Usuario').fill('atabey');
    await page.getByLabel('Contraseña').fill('db-secret');
    await page.getByRole('button', { name: 'Probar conexión' }).click();
    await expect(page.getByText('Conexión exitosa.')).toBeVisible();
    await page.getByRole('button', { name: 'Continuar' }).click();

    await page.getByLabel('Nombre del administrador').fill('Ernie');
    await page.getByLabel('Correo del administrador').fill('admin@example.com');
    await page.getByLabel('Contraseña', { exact: true }).fill('a-strong-pass-1');
    await page.getByLabel('Idioma por defecto').selectOption('es');
    await page.getByRole('button', { name: 'Instalar' }).click();

    await expect(page.getByRole('heading', { name: 'Atabey está instalado' })).toBeVisible();
    await expect(
      page.getByRole('heading', { name: 'Último paso: la tarea programada' }),
    ).toBeVisible();
    await expect(page.getByText('* * * * * cd /core && php artisan schedule:run')).toBeVisible();
    expect(installBody).toMatchObject({
      database: { database: 'atabey', username: 'atabey', password: 'db-secret' },
      locale: 'es',
      admin: { name: 'Ernie', email: 'admin@example.com' },
    });
  });

  test('shows the message of a wrong token and lets the person retry', async ({ page }) => {
    await stubStatus(page, 'ready_to_install');
    await page.route('**/api/install/requirements', (route) =>
      route.fulfill({
        status: 403,
        json: { code: 'invalid_token', message: 'The installer token is not correct.' },
      }),
    );
    await page.goto('/install');

    await page.getByLabel('Token').fill('wrong');
    await page.getByRole('button', { name: 'Continue' }).click();

    await expect(page.getByRole('alert')).toContainText('The installer token is not correct.');
    await expect(page.getByLabel('Token')).toBeEditable();
  });

  test('runs an update when the token was changed', async ({ page }) => {
    await stubStatus(page, 'ready_to_update', '0.1.0');
    await page.route('**/api/install/update', (route) =>
      route.fulfill({ json: { from: '0.1.0', to: '0.2.0' } }),
    );
    await page.goto('/install');

    await expect(page.getByText('from version 0.1.0 to 0.2.0')).toBeVisible();
    await page.getByLabel('Token').fill('the-new-token');
    await page.getByRole('button', { name: 'Update now' }).click();

    await expect(page.getByRole('heading', { name: 'Update complete' })).toBeVisible();
  });
});
