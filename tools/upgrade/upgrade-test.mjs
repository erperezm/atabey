/**
 * Upgrade test (tier 3): installs the previous release, puts the new code over it the way the
 * cPanel deploy does, runs the web updater and checks that nothing was lost.
 *
 *   npm run test:upgrade
 *
 * Needs an EMPTY MariaDB database, PHP 8.4, Composer, Node and Git with the release tags.
 * Settings (environment variables, all optional except the database name and user):
 *
 *   ATABEY_UPGRADE_FROM         git ref to upgrade from (default: the newest v1.2.3 tag before HEAD)
 *   ATABEY_UPGRADE_DB_HOST      127.0.0.1        ATABEY_UPGRADE_DB_PORT      3306
 *   ATABEY_UPGRADE_DB_NAME      (required)       ATABEY_UPGRADE_DB_USER      (required)
 *   ATABEY_UPGRADE_DB_PASSWORD  ''               ATABEY_UPGRADE_PORT         8099 (local web server)
 *   ATABEY_PHP, ATABEY_COMPOSER                  the binaries the package build uses
 *
 * With no earlier release the test has nothing to upgrade from and passes with a notice.
 */
import { execFileSync, spawn } from 'node:child_process';
import {
  cpSync,
  existsSync,
  mkdirSync,
  mkdtempSync,
  readFileSync,
  readdirSync,
  rmSync,
  writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

import { pickPreviousTag } from './previous-version.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
const env = process.env;
const php = env.ATABEY_PHP ?? 'php';
const port = Number(env.ATABEY_UPGRADE_PORT ?? 8099);
const base = `http://127.0.0.1:${port}`;

const sh = (cmd, args, cwd = root, extraEnv = {}) =>
  execFileSync(cmd, args, {
    cwd,
    encoding: 'utf8',
    stdio: ['ignore', 'pipe', 'inherit'],
    env: { ...env, ...extraEnv },
  }).trim();
const step = (message) => console.log(`\n==> ${message}`);

function previousRef() {
  if (env.ATABEY_UPGRADE_FROM) return env.ATABEY_UPGRADE_FROM;
  const all = sh('git', ['tag', '--sort=-v:refname']).split('\n').filter(Boolean);
  const atHead = sh('git', ['tag', '--points-at', 'HEAD']).split('\n').filter(Boolean);
  return pickPreviousTag(all, atHead);
}

/** Builds the cPanel package of the code in `dir` into `out`. */
function buildPackage(dir, out) {
  sh('npm', ['ci', '--ignore-scripts'], dir);
  sh('npm', ['ci'], join(dir, 'frontend'));
  sh('npm', ['run', 'package', '--', '--skip-zip', '--out', out], dir);
}

/** Copies a package to the live folders with the real deploy script, as cPanel does. */
function deploy(pkg, work, live) {
  const release = join(work, `release-${Date.now()}`);
  mkdirSync(release, { recursive: true });
  cpSync(join(pkg, 'atabey-public'), join(release, 'atabey-public'), { recursive: true });
  cpSync(join(pkg, 'atabey-core'), join(release, 'atabey-core'), { recursive: true });
  writeFileSync(join(release, 'MODE'), 'full\n');
  // Point the public part at the private core, like the publish workflow does.
  const index = join(release, 'atabey-public', 'api', 'index.php');
  writeFileSync(
    index,
    readFileSync(index, 'utf8').replace(
      "const ATABEY_CORE_PATH = '';",
      `const ATABEY_CORE_PATH = '${live.core}';`,
    ),
  );
  sh('bash', [join(root, 'tools', 'deploy', 'deploy.sh')], release, {
    ATABEY_PUBLIC_DIR: live.public,
    ATABEY_CORE_DIR: live.core,
  });
}

async function call(method, path, { token, body } = {}) {
  const response = await fetch(`${base}/api${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(token ? { 'X-Install-Token': token } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  });
  const text = await response.text();
  let json;
  try {
    json = JSON.parse(text);
  } catch {
    throw new Error(`${method} ${path}: not JSON (HTTP ${response.status}): ${text.slice(0, 300)}`);
  }
  return { status: response.status, json };
}

function assert(condition, message) {
  if (!condition) throw new Error(`FAILED: ${message}`);
  console.log(`  ok: ${message}`);
}

async function waitForServer() {
  for (let i = 0; i < 40; i++) {
    try {
      await fetch(`${base}/api/install/status`);
      return;
    } catch {
      await new Promise((r) => setTimeout(r, 250));
    }
  }
  throw new Error('The PHP web server did not start.');
}

function mysql(sql) {
  return sh('mysql', [
    `-h${env.ATABEY_UPGRADE_DB_HOST ?? '127.0.0.1'}`,
    `-P${env.ATABEY_UPGRADE_DB_PORT ?? '3306'}`,
    `-u${env.ATABEY_UPGRADE_DB_USER}`,
    `-p${env.ATABEY_UPGRADE_DB_PASSWORD ?? ''}`,
    env.ATABEY_UPGRADE_DB_NAME,
    '-N',
    '-B',
    '-e',
    sql,
  ]);
}

async function main() {
  for (const name of ['ATABEY_UPGRADE_DB_NAME', 'ATABEY_UPGRADE_DB_USER']) {
    if (!env[name]) throw new Error(`${name} is required.`);
  }

  const from = previousRef();
  if (!from) {
    console.log(
      '::notice::No earlier release tag: there is nothing to upgrade from, so the upgrade test is skipped.',
    );
    return;
  }

  const work = mkdtempSync(join(tmpdir(), 'atabey-upgrade-'));
  const live = { public: join(work, 'live', 'public'), core: join(work, 'live', 'core') };
  const previousTree = join(work, 'previous');
  let server;

  try {
    step(`Building the previous version (${from}) and the new one`);
    sh('git', ['worktree', 'add', '--detach', previousTree, from]);
    buildPackage(previousTree, join(work, 'previous-package'));
    buildPackage(root, join(work, 'new-package'));
    const newVersion = JSON.parse(readFileSync(join(root, 'package.json'), 'utf8')).version;

    step('Deploying and installing the previous version');
    deploy(join(work, 'previous-package'), work, live);
    const token = 'upgrade-test-token-0123456789';
    writeFileSync(join(live.core, 'install.token'), `${token}\n`);

    // Router for PHP's built-in server: what Apache's .htaccess does in production.
    const router = join(work, 'router.php');
    writeFileSync(
      router,
      `<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/(api|sanctum)(/|$)#', $path)) {
    require ${JSON.stringify(join(live.public, 'api', 'index.php'))};
    return true;
}
return false;
`,
    );
    server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', live.public, router], {
      stdio: 'ignore',
    });
    await waitForServer();

    const installBody = {
      database: {
        host: env.ATABEY_UPGRADE_DB_HOST ?? '127.0.0.1',
        port: Number(env.ATABEY_UPGRADE_DB_PORT ?? 3306),
        database: env.ATABEY_UPGRADE_DB_NAME,
        username: env.ATABEY_UPGRADE_DB_USER,
        password: env.ATABEY_UPGRADE_DB_PASSWORD ?? '',
      },
      app_url: base,
      locale: 'en',
      admin: { name: 'Upgrade Admin', email: 'upgrade@example.com', password: 'a-strong-pass-1' },
    };
    const installed = await call('POST', '/install', { token, body: installBody });
    assert(installed.status === 201, `the previous version installs (HTTP ${installed.status})`);
    const installedVersion = installed.json.version;

    const before = Number(mysql('SELECT COUNT(*) FROM migrations'));
    mysql(
      "INSERT INTO users (name, email, password, created_at, updated_at) VALUES ('Keep Me', 'keep@example.com', 'x', NOW(), NOW())",
    );
    const usersBefore = Number(mysql('SELECT COUNT(*) FROM users'));

    step(`Putting the new version (${newVersion}) over it`);
    server.kill();
    deploy(join(work, 'new-package'), work, live);
    writeFileSync(join(live.core, 'install.token'), `${token}-changed\n`); // opens the updater
    server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', live.public, router], {
      stdio: 'ignore',
    });
    await waitForServer();

    const status = await call('GET', '/install/status');
    assert(
      status.json.state === 'ready_to_update',
      `the installer offers the update (state: ${status.json.state})`,
    );
    assert(
      status.json.installed_version === installedVersion,
      `it remembers the installed version (${installedVersion})`,
    );

    const updated = await call('POST', '/install/update', { token: `${token}-changed` });
    assert(updated.status === 200, `the updater succeeds (HTTP ${updated.status})`);
    assert(updated.json.to === newVersion, `it reports the new version (${updated.json.to})`);

    step('Checking nothing was lost');
    const health = await call('GET', '/health');
    assert(
      health.json.version === newVersion,
      `/api/health runs the new version (${health.json.version})`,
    );
    assert(
      Number(mysql('SELECT COUNT(*) FROM users')) === usersBefore,
      'every user is still there',
    );
    assert(
      mysql("SELECT COUNT(*) FROM users WHERE email='upgrade@example.com'") === '1',
      'the administrator is still there',
    );
    assert(
      Number(mysql('SELECT COUNT(*) FROM migrations')) >= before,
      'the migration history was kept',
    );

    const expected = readdirSync(join(live.core, 'database', 'migrations')).filter((f) =>
      f.endsWith('.php'),
    ).length;
    assert(
      Number(mysql('SELECT COUNT(*) FROM migrations')) === expected,
      `all ${expected} migrations of the new version ran`,
    );
    assert(existsSync(join(live.core, '.env')), 'the .env of the installation was kept');
    console.log(`\nUpgrade from ${from} to ${newVersion} works.`);
  } finally {
    server?.kill();
    try {
      sh('git', ['worktree', 'remove', '--force', previousTree]);
    } catch {
      // nothing to remove
    }
    if (!env.ATABEY_UPGRADE_KEEP) rmSync(work, { recursive: true, force: true });
  }
}

main().catch((error) => {
  console.error(error.message);
  process.exit(1);
});
