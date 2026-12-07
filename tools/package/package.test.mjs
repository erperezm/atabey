/**
 * Checks the output of `npm run package` (run it first).
 *
 *   npm run package && npm run test:package
 *
 * The main point: nothing private may end up in the folder that goes to public_html.
 */
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
const outDir = resolve(root, process.env.ATABEY_PACKAGE_DIR ?? 'dist');
const publicDir = join(outDir, 'atabey-public');
const coreDir = join(outDir, 'atabey-core');
const version = JSON.parse(readFileSync(join(root, 'package.json'), 'utf8')).version;

function walk(dir) {
  return readdirSync(dir, { withFileTypes: true }).flatMap((entry) =>
    entry.isDirectory() ? walk(join(dir, entry.name)) : [join(dir, entry.name)],
  );
}

const publicFiles = walk(publicDir).map((file) => relative(publicDir, file));

test('the package was built', () => {
  assert.ok(existsSync(publicDir), `run "npm run package" first (missing ${publicDir})`);
  assert.ok(existsSync(coreDir), `run "npm run package" first (missing ${coreDir})`);
});

test('public part: only the Angular app, .htaccess and api/index.php', () => {
  assert.ok(publicFiles.includes('index.html'));
  assert.ok(publicFiles.includes('.htaccess'));
  assert.ok(publicFiles.includes('api/index.php'));
  assert.ok(publicFiles.includes('i18n/en.json') && publicFiles.includes('i18n/es.json'));
  assert.ok(
    publicFiles.some((file) => /^main-.*\.js$/.test(file)),
    'Angular bundle is missing',
  );
});

test('public part: no private file can be reached from the web', () => {
  const phpFiles = publicFiles.filter((file) => file.endsWith('.php'));
  assert.deepEqual(
    phpFiles,
    ['api/index.php'],
    'the only PHP file in public_html is api/index.php',
  );

  const forbidden = [
    /^vendor\//,
    /^app\//,
    /^config\//,
    /^database\//,
    /^storage\//,
    /^bootstrap\//,
  ];
  const forbiddenNames = ['.env', '.env.example', 'artisan', 'composer.json', 'composer.lock'];
  for (const file of publicFiles) {
    assert.ok(!forbidden.some((pattern) => pattern.test(file)), `${file} must not be public`);
    assert.ok(!forbiddenNames.includes(file), `${file} must not be public`);
  }
});

test('public .htaccess forces HTTPS and sets the security headers', () => {
  const htaccess = readFileSync(join(publicDir, '.htaccess'), 'utf8');
  const redirect = htaccess.indexOf('RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]');
  assert.ok(redirect > -1, 'plain http is redirected to https');
  assert.ok(redirect < htaccess.indexOf('api/index.php [L]'), 'before any other rule');
  assert.match(htaccess, /X-Content-Type-Options "nosniff"/);
  assert.match(htaccess, /X-Frame-Options "DENY"/);
  assert.match(htaccess, /Strict-Transport-Security/);
});

test('public .htaccess keeps /api and /sanctum out of the Angular rewrite', () => {
  const htaccess = readFileSync(join(publicDir, '.htaccess'), 'utf8');
  const apiRule = htaccess.indexOf('RewriteRule ^(api|sanctum)(/|$) api/index.php [L]');
  const angularRule = htaccess.indexOf('RewriteRule ^ index.html [L]');
  assert.ok(apiRule !== -1, 'API rule is missing');
  assert.ok(angularRule !== -1, 'Angular fallback rule is missing');
  assert.ok(apiRule < angularRule, 'the API rule must come before the Angular fallback');
  assert.match(htaccess, /Options -MultiViews -Indexes/);
});

test('api/index.php has one documented place to set the core path', () => {
  const index = readFileSync(join(publicDir, 'api', 'index.php'), 'utf8');
  assert.equal((index.match(/const ATABEY_CORE_PATH\b/g) ?? []).length, 1);
  assert.match(index, /THE ONLY PLACE TO CONFIGURE/);
  assert.match(index, /OUTSIDE public_html/);
});

test('core: production dependencies only, no tests, no local state', () => {
  assert.ok(existsSync(join(coreDir, 'vendor', 'autoload.php')));
  assert.ok(existsSync(join(coreDir, 'artisan')));
  assert.ok(existsSync(join(coreDir, 'bootstrap', 'cache', 'packages.php')), 'package manifest');
  assert.ok(
    !existsSync(join(coreDir, 'bootstrap', 'cache', 'config.php')),
    'config must not be cached',
  );

  for (const absent of ['.env', 'tests', 'phpunit.xml', 'phpstan.neon', 'public', 'node_modules']) {
    assert.ok(!existsSync(join(coreDir, absent)), `${absent} must not ship`);
  }
  for (const devPackage of [
    'phpunit/phpunit',
    'laravel/pint',
    'mockery/mockery',
    'fakerphp/faker',
  ]) {
    assert.ok(
      !existsSync(join(coreDir, 'vendor', devPackage)),
      `${devPackage} is a dev dependency`,
    );
  }
});

test('core: no Git metadata is shipped inside vendor', () => {
  const gitFolders = walk(join(coreDir, 'vendor')).filter((file) =>
    file.split('/').includes('.git'),
  );
  assert.deepEqual(gitFolders, []);
});

test('core: writable folders exist and start empty', () => {
  for (const folder of [
    'storage/app',
    'storage/framework/cache',
    'storage/framework/sessions',
    'storage/framework/views',
    'storage/logs',
    'bootstrap/cache',
  ]) {
    assert.ok(statSync(join(coreDir, folder)).isDirectory(), `${folder} is missing`);
  }
  assert.deepEqual(readdirSync(join(coreDir, 'storage', 'logs')), ['.gitignore']);
});

test('core: the VERSION file carries the release version', () => {
  assert.equal(readFileSync(join(coreDir, 'VERSION'), 'utf8').trim(), version);
});

test('core: a .htaccess refuses web access if the folder is exposed by mistake', () => {
  const htaccess = readFileSync(join(coreDir, '.htaccess'), 'utf8');
  assert.match(htaccess, /Require all denied/);
});

test('the zip holds both folders', () => {
  const zip = join(outDir, `atabey-${version}.zip`);
  if (!existsSync(zip)) {
    return; // built with --skip-zip
  }
  const listing = execFileSync('unzip', ['-Z1', zip], {
    encoding: 'utf8',
    maxBuffer: 256 * 1024 * 1024,
  }).split('\n');
  assert.ok(listing.includes('atabey-public/index.html'));
  assert.ok(listing.includes('atabey-public/.htaccess'));
  assert.ok(listing.includes('atabey-public/api/index.php'));
  assert.ok(listing.includes('atabey-core/artisan'));
  assert.ok(listing.includes('atabey-core/.htaccess'));
});
