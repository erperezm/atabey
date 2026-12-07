import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import {
  chmodSync,
  existsSync,
  mkdirSync,
  mkdtempSync,
  readFileSync,
  readdirSync,
  rmSync,
  symlinkSync,
  writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { after, beforeEach, test } from 'node:test';
import { fileURLToPath } from 'node:url';

/**
 * deploy.sh is what cPanel runs on the server, so it is tested against throw-away folders:
 * a fake release tree and fake live folders.
 */
const script = resolve(dirname(fileURLToPath(import.meta.url)), 'deploy.sh');
const root = mkdtempSync(join(tmpdir(), 'atabey-deploy-'));
const release = join(root, 'release');
const pub = join(root, 'public_html', 'atabey');
const core = join(root, 'atabey_data');

const put = (file, content = 'x') => {
  mkdirSync(dirname(file), { recursive: true });
  writeFileSync(file, content);
};

const run = (mode, extraPath) => {
  put(join(release, 'MODE'), `${mode}\n`);
  return execFileSync('bash', [script], {
    cwd: release,
    encoding: 'utf8',
    env: {
      ...process.env,
      ...(extraPath ? { PATH: extraPath } : {}),
      ATABEY_PUBLIC_DIR: pub,
      ATABEY_CORE_DIR: core,
    },
  });
};

beforeEach(() => {
  rmSync(root, { recursive: true, force: true });
  put(join(release, 'atabey-public', 'index.html'), 'new app');
  put(join(release, 'atabey-public', '.htaccess'), 'rewrite');
  put(join(release, 'atabey-public', 'api', 'index.php'), '<?php // new');
  put(join(release, 'atabey-core', 'artisan'), 'new artisan');
  put(join(release, 'atabey-core', 'VERSION'), '0.2.0');
  put(join(release, 'atabey-core', 'vendor', 'autoload.php'), '<?php // autoload');
  put(join(release, 'atabey-core', 'storage', 'logs', '.gitignore'), '*');
  put(join(release, 'atabey-core', 'bootstrap', 'cache', 'packages.php'), 'new packages');
  put(join(release, 'atabey-core', 'bootstrap', 'cache', 'services.php'), 'new services');
});

after(() => rmSync(root, { recursive: true, force: true }));

test('access-test only creates claudeWasHere.txt in both folders', () => {
  run('access-test');

  assert.ok(existsSync(join(pub, 'claudeWasHere.txt')));
  assert.ok(existsSync(join(core, 'claudeWasHere.txt')));
  assert.deepEqual(readdirSync(pub), ['claudeWasHere.txt']);
  assert.deepEqual(readdirSync(core), ['claudeWasHere.txt']);
});

test('an unknown mode fails and copies nothing', () => {
  assert.throws(() => run('whatever'));
  assert.ok(!existsSync(join(pub, 'index.html')));
});

test('full refuses an incomplete release and copies nothing', () => {
  put(join(core, 'artisan'), 'working artisan');
  rmSync(join(release, 'atabey-core', 'vendor'), { recursive: true });

  assert.throws(() => run('full'), /vendor\/autoload\.php is missing/);

  assert.equal(readFileSync(join(core, 'artisan'), 'utf8'), 'working artisan');
  assert.ok(!existsSync(join(pub, 'index.html')));
});

test('full copies both parts and creates the writable folders', () => {
  run('full');

  assert.equal(readFileSync(join(pub, 'index.html'), 'utf8'), 'new app');
  assert.ok(existsSync(join(pub, '.htaccess')));
  assert.equal(readFileSync(join(core, 'VERSION'), 'utf8'), '0.2.0');
  assert.ok(existsSync(join(core, 'storage', 'logs', '.gitignore')));
  assert.ok(existsSync(join(core, 'bootstrap', 'cache', 'packages.php')));
  assert.ok(existsSync(join(core, 'vendor', 'autoload.php')));
});

test('full never touches .env, install.token or storage', () => {
  put(join(core, '.env'), 'APP_KEY=secret');
  put(join(core, 'install.token'), 'my-token');
  put(join(core, 'storage', 'app', 'installed.json'), '{"version":"0.1.0"}');
  put(join(core, 'storage', 'logs', 'laravel.log'), 'a log line');

  run('full');

  assert.equal(readFileSync(join(core, '.env'), 'utf8'), 'APP_KEY=secret');
  assert.equal(readFileSync(join(core, 'install.token'), 'utf8'), 'my-token');
  assert.equal(
    readFileSync(join(core, 'storage', 'app', 'installed.json'), 'utf8'),
    '{"version":"0.1.0"}',
  );
  assert.equal(readFileSync(join(core, 'storage', 'logs', 'laravel.log'), 'utf8'), 'a log line');
});

test('full removes files of the old version and the cached config', () => {
  put(join(pub, 'old-chunk.js'), 'old');
  put(join(core, 'app', 'Removed.php'), 'old');
  put(join(core, 'bootstrap', 'cache', 'config.php'), 'cached config of the old version');
  put(join(core, 'bootstrap', 'cache', 'packages.php'), 'old packages');

  run('full');

  assert.ok(!existsSync(join(pub, 'old-chunk.js')));
  assert.ok(!existsSync(join(core, 'app', 'Removed.php')));
  assert.ok(!existsSync(join(core, 'bootstrap', 'cache', 'config.php')));
  assert.equal(
    readFileSync(join(core, 'bootstrap', 'cache', 'packages.php'), 'utf8'),
    'new packages',
  );
});

test('full keeps the access test files out of the way of the sync', () => {
  run('access-test');
  run('full');

  assert.ok(existsSync(join(pub, 'claudeWasHere.txt')));
  assert.ok(existsSync(join(core, 'claudeWasHere.txt')));
});

test('full still works when the server has no rsync (copy only)', () => {
  // A PATH with just the tools the script needs, and no rsync.
  const bin = join(root, 'bin');
  mkdirSync(bin, { recursive: true });
  for (const tool of ['bash', 'tr', 'mkdir', 'cp', 'rm', 'find']) {
    const found = ['/usr/bin', '/bin']
      .map((dir) => join(dir, tool))
      .find((file) => existsSync(file));
    symlinkSync(found, join(bin, tool));
  }
  chmodSync(bin, 0o755);

  const output = run('full', bin);

  assert.match(output, /Deployed to/);
  assert.equal(readFileSync(join(pub, 'index.html'), 'utf8'), 'new app');
});
