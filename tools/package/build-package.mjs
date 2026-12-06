#!/usr/bin/env node
/**
 * Builds the cPanel delivery package (ATB-0.7).
 *
 *   npm run package [-- --base-href /atabey/ --out dist]
 *
 * Output (inside --out, default `dist/`):
 *   atabey-public/   goes to public_html (Angular build, .htaccess, api/index.php)
 *   atabey-core/     goes to a private folder outside public_html (Laravel with vendor, no dev tools)
 *   atabey-<version>.zip   both folders, ready to upload
 *
 * Environment:
 *   ATABEY_PHP       PHP binary used to run artisan (default `php`; must be PHP 8.4)
 *   ATABEY_COMPOSER  Composer command (default `composer`)
 */
import { execFileSync } from 'node:child_process';
import {
  cpSync,
  existsSync,
  mkdirSync,
  readdirSync,
  readFileSync,
  rmSync,
  writeFileSync,
} from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parseArgs } from 'node:util';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
const templates = join(root, 'tools', 'package', 'templates');

const { values: options } = parseArgs({
  options: {
    'base-href': { type: 'string', default: '/' },
    out: { type: 'string', default: 'dist' },
    'skip-zip': { type: 'boolean', default: false },
  },
});

const baseHref = normalizeBaseHref(options['base-href']);
const outDir = resolve(root, options.out);
const publicDir = join(outDir, 'atabey-public');
const coreDir = join(outDir, 'atabey-core');
const php = process.env.ATABEY_PHP ?? 'php';
const composer = (process.env.ATABEY_COMPOSER ?? 'composer').split(' ');
const version = JSON.parse(readFileSync(join(root, 'package.json'), 'utf8')).version;

/** Files and folders of backend/ that never ship: tests, tooling and local state. */
const CORE_EXCLUDES = new Set([
  'tests',
  'vendor',
  '.env',
  '.phpunit.cache',
  'phpunit.xml',
  'phpstan.neon',
  'pint.json',
  'README.md',
  'public', // the public part is built separately
  'node_modules',
]);

function normalizeBaseHref(value) {
  let href = value.startsWith('/') ? value : `/${value}`;
  if (!href.endsWith('/')) href += '/';
  return href;
}

function run(command, args, cwd, env = {}) {
  console.log(`$ ${[command, ...args].join(' ')}  (${cwd.replace(root, '.')})`);
  execFileSync(command, args, { cwd, stdio: 'inherit', env: { ...process.env, PWD: cwd, ...env } });
}

/** Removes Git metadata that Composer leaves when a package is installed from source. */
function removeGitMetadata(dir) {
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const path = join(dir, entry.name);
    if (entry.name === '.git') {
      rmSync(path, { recursive: true, force: true });
    } else if (entry.isDirectory()) {
      removeGitMetadata(path);
    }
  }
}

function buildPublic() {
  console.log('\n== Public part ==');
  run('npm', ['run', 'build'], join(root, 'frontend'));

  const browserBuild = join(root, 'frontend', 'dist', 'atabey-frontend', 'browser');
  if (!existsSync(browserBuild)) {
    throw new Error(`Angular build not found at ${browserBuild}`);
  }
  cpSync(browserBuild, publicDir, { recursive: true });

  // One Angular build serves any folder: only <base href> changes.
  const indexPath = join(publicDir, 'index.html');
  const html = readFileSync(indexPath, 'utf8');
  if (!/<base href="[^"]*"\s*\/?>/.test(html)) {
    throw new Error('index.html has no <base href>');
  }
  writeFileSync(indexPath, html.replace(/<base href="[^"]*"\s*\/?>/, `<base href="${baseHref}">`));

  cpSync(join(templates, 'public.htaccess'), join(publicDir, '.htaccess'));
  mkdirSync(join(publicDir, 'api'), { recursive: true });
  cpSync(join(templates, 'api-index.php'), join(publicDir, 'api', 'index.php'));
}

function buildCore() {
  console.log('\n== Core ==');
  const backend = join(root, 'backend');
  cpSync(backend, coreDir, {
    recursive: true,
    filter: (source) => {
      const relative = source.slice(backend.length + 1);
      return !CORE_EXCLUDES.has(relative.split('/')[0]);
    },
  });

  // Runtime state never ships: logs, caches, sessions, compiled views.
  for (const folder of [
    'storage/logs',
    'storage/framework/cache',
    'storage/framework/sessions',
    'storage/framework/views',
    'storage/framework/testing',
    'bootstrap/cache',
  ]) {
    rmSync(join(coreDir, folder), { recursive: true, force: true });
    mkdirSync(join(coreDir, folder), { recursive: true });
    writeFileSync(join(coreDir, folder, '.gitignore'), '*\n!.gitignore\n');
  }
  mkdirSync(join(coreDir, 'storage', 'app', 'public'), { recursive: true });

  // Production dependencies only. Scripts are skipped: package discovery runs below with
  // the right PHP, and nothing in the package may depend on the build machine.
  run(
    composer[0],
    [
      ...composer.slice(1),
      'install',
      '--no-dev',
      '--no-interaction',
      '--no-scripts',
      '--prefer-dist',
      '--optimize-autoloader',
      '--classmap-authoritative',
    ],
    coreDir,
  );

  removeGitMetadata(join(coreDir, 'vendor'));

  // Generate the package manifest now, so the first request does not need to write it.
  run(php, ['artisan', 'package:discover', '--ansi'], coreDir, { APP_ENV: 'production' });

  // The configuration is NOT cached: the installer creates .env and caches it (ATB-0.8).
  rmSync(join(coreDir, 'bootstrap', 'cache', 'config.php'), { force: true });

  // Version of this release. It is a file, not a .env value, so uploading a new core over an
  // old one also updates the version while the administrator keeps their .env (ATB-0.8).
  writeFileSync(join(coreDir, 'VERSION'), `${version}\n`);

  cpSync(join(templates, 'core.htaccess'), join(coreDir, '.htaccess'));
}

function zipPackage() {
  const zipPath = join(outDir, `atabey-${version}.zip`);
  rmSync(zipPath, { force: true });
  run('zip', ['-qr', zipPath, 'atabey-public', 'atabey-core', '-x', '*/.DS_Store'], outDir);
  console.log(`\nPackage: ${zipPath.replace(root, '.')}`);
}

rmSync(outDir, { recursive: true, force: true });
mkdirSync(outDir, { recursive: true });
buildPublic();
buildCore();
if (!options['skip-zip']) zipPackage();
console.log(`\nAtabey ${version} packaged (base href ${baseHref}).`);
