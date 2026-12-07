import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';

import { translocoTesting } from '../../../testing/transloco-testing';
import { InstallState } from './install-api';
import { InstallPage } from './install-page';

describe('InstallPage', () => {
  let fixture: ComponentFixture<InstallPage>;
  let http: HttpTestingController;

  const root = () => fixture.nativeElement as HTMLElement;
  const text = () => root().textContent ?? '';

  function open(state: InstallState, installed: string | null = null): void {
    fixture = TestBed.createComponent(InstallPage);
    fixture.detectChanges();
    http.expectOne('api/install/status').flush({
      state,
      version: '0.2.0',
      installed_version: installed,
      token_min_length: 20,
    });
    fixture.detectChanges();
  }

  function type(selector: string, value: string): void {
    const input = root().querySelector<HTMLInputElement>(selector)!;
    input.value = value;
    input.dispatchEvent(new Event('input'));
    fixture.detectChanges();
  }

  function click(label: string): void {
    const button = [...root().querySelectorAll('button')].find((b) =>
      b.textContent?.includes(label),
    )!;
    button.click();
    fixture.detectChanges();
  }

  const okChecks = {
    passes: true,
    checks: [{ key: 'php_version', label: 'PHP >= 8.4.0', ok: true, detail: '8.4.27' }],
  };

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [InstallPage, translocoTesting],
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('explains how to enable the installer when the token file is missing', () => {
    open('token_missing');

    expect(text()).toContain('The installer is not enabled');
    expect(text()).toContain('at least 20 characters');
  });

  it('says the installer is closed once installed', () => {
    open('locked', '0.2.0');

    expect(text()).toContain('The installer is closed');
    expect(text()).toContain('installed version: 0.2.0');
  });

  it('shows the API message when the status cannot be loaded', () => {
    fixture = TestBed.createComponent(InstallPage);
    fixture.detectChanges();
    http
      .expectOne('api/install/status')
      .flush({ message: 'Boom' }, { status: 500, statusText: 'x' });
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('Boom');
  });

  it('keeps the continue button disabled until a token is typed', () => {
    open('ready_to_install');

    const next = root().querySelector<HTMLButtonElement>('button[type="submit"]')!;
    expect(next.disabled).toBe(true);
    type('#token', 'a-secret');
    expect(next.disabled).toBe(false);
  });

  it('shows the API error and stays on the token step when the token is wrong', () => {
    open('ready_to_install');
    type('#token', 'wrong');
    click('Continue');

    http
      .expectOne('api/install/requirements')
      .flush(
        { code: 'invalid_token', message: 'The installer token is not correct.' },
        { status: 403, statusText: 'Forbidden' },
      );
    fixture.detectChanges();

    expect(root().querySelector('[role="alert"]')?.textContent).toContain('not correct');
    expect(text()).toContain('Installer token');
  });

  it('walks the wizard from the token to the end', () => {
    open('ready_to_install');

    type('#token', 'a-secret');
    click('Continue');
    const requirements = http.expectOne('api/install/requirements');
    expect(requirements.request.headers.get('X-Install-Token')).toBe('a-secret');
    requirements.flush(okChecks);
    fixture.detectChanges();
    expect(text()).toContain('PHP >= 8.4.0');

    click('Continue');
    expect(text()).toContain('Use an empty MariaDB database');
    // Continue stays disabled until the connection was tested.
    const next = [...root().querySelectorAll('button')].find((b) =>
      b.textContent?.includes('Continue'),
    )!;
    expect(next.disabled).toBe(true);
    type('#db-name', 'atabey');
    type('#db-user', 'atabey');
    click('Test connection');
    http.expectOne('api/install/database').flush({ server_version: '10.11' });
    fixture.detectChanges();
    expect(text()).toContain('Connection successful.');

    click('Continue');
    type('#admin-name', 'Ernie');
    type('#admin-email', 'admin@example.com');
    type('#admin-pass', 'a-strong-pass-1');
    click('Install');
    const install = http.expectOne('api/install');
    expect(install.request.body).toMatchObject({
      database: { host: '127.0.0.1', port: 3306, database: 'atabey', username: 'atabey' },
      locale: 'en',
      admin: { name: 'Ernie', email: 'admin@example.com' },
    });
    install.flush({ version: '0.2.0' });
    fixture.detectChanges();

    expect(text()).toContain('Atabey is installed');

    // The last screen asks whether the cron job runs yet, and shows the line to create it.
    const scheduler = http.expectOne('api/install/scheduler');
    expect(scheduler.request.headers.get('X-Install-Token')).toBe('a-secret');
    scheduler.flush({
      last_run_at: null,
      healthy: false,
      every_minute: null,
      cron_command: '* * * * * cd /core && php artisan schedule:run',
    });
    fixture.detectChanges();

    expect(text()).toContain('* * * * * cd /core && php artisan schedule:run');
    expect(text()).toContain('It has not run yet');
  });

  it.each([
    [
      { last_run_at: '2026-12-07T10:00:00-04:00', healthy: true, every_minute: true },
      'every minute.',
    ],
    [
      { last_run_at: '2026-12-07T10:00:00-04:00', healthy: true, every_minute: false },
      'less often',
    ],
    [
      { last_run_at: '2026-12-07T10:00:00-04:00', healthy: false, every_minute: null },
      'not in the last minutes',
    ],
  ])('explains the scheduler state %j', (state, message) => {
    open('ready_to_install');
    type('#token', 'a-secret');
    click('Continue');
    http.expectOne('api/install/requirements').flush(okChecks);
    fixture.detectChanges();
    click('Continue');
    type('#db-name', 'atabey');
    type('#db-user', 'atabey');
    click('Test connection');
    http.expectOne('api/install/database').flush({ server_version: '10.11' });
    fixture.detectChanges();
    click('Continue');
    type('#admin-name', 'Ernie');
    type('#admin-email', 'admin@example.com');
    type('#admin-pass', 'a-strong-pass-1');
    click('Install');
    http.expectOne('api/install').flush({ version: '0.2.0' });
    http.expectOne('api/install/scheduler').flush({ ...state, cron_command: '* * * * * x' });
    fixture.detectChanges();

    click('Check now');
    http.expectOne('api/install/scheduler').flush({ ...state, cron_command: '* * * * * x' });
    fixture.detectChanges();

    expect(text()).toContain(message);
  });

  it('blocks the next step while a requirement fails', () => {
    open('ready_to_install');
    type('#token', 'a-secret');
    click('Continue');
    http.expectOne('api/install/requirements').flush({
      passes: false,
      checks: [{ key: 'ext_pdo', label: 'PHP extension pdo', ok: false, detail: 'missing' }],
    });
    fixture.detectChanges();

    const next = [...root().querySelectorAll('button')].find((b) =>
      b.textContent?.includes('Continue'),
    )!;
    expect(next.disabled).toBe(true);
    expect(text()).toContain('Fix the failed checks');
  });

  it('requires testing the database again after editing it', () => {
    open('ready_to_install');
    type('#token', 'a-secret');
    click('Continue');
    http.expectOne('api/install/requirements').flush(okChecks);
    fixture.detectChanges();
    click('Continue');
    type('#db-name', 'atabey');
    type('#db-user', 'atabey');
    click('Test connection');
    http.expectOne('api/install/database').flush({ server_version: '10.11' });
    fixture.detectChanges();

    type('#db-pass', 'changed');

    expect(text()).not.toContain('Connection successful.');
  });

  it('runs an update with the new token and reports the new version', () => {
    open('ready_to_update', '0.1.0');
    expect(text()).toContain('from version 0.1.0 to 0.2.0');

    type('#token', 'the-new-token');
    click('Update now');
    const update = http.expectOne('api/install/update');
    expect(update.request.headers.get('X-Install-Token')).toBe('the-new-token');
    update.flush({ from: '0.1.0', to: '0.2.0' });
    fixture.detectChanges();

    expect(text()).toContain('Update complete');
    expect(text()).toContain('version 0.2.0');
  });
});
