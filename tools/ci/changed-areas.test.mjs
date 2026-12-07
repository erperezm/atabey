import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';

const script = resolve(dirname(fileURLToPath(import.meta.url)), 'changed-areas.sh');
let repo;

const git = (...args) => execFileSync('git', args, { cwd: repo, encoding: 'utf8' }).trim();

/**
 * Commits the given files on top of the base commit and returns what the script says.
 * `extraEnv` may be a function, to read the new commit.
 */
function areasFor(files, extraEnv = {}) {
  git('checkout', '-q', '--detach', 'base');
  for (const file of files) {
    mkdirSync(dirname(join(repo, file)), { recursive: true });
    writeFileSync(join(repo, file), `${Math.random()}\n`);
  }
  git('add', '-A');
  git('-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-q', '-m', 'change');
  const output = execFileSync('bash', [script], {
    cwd: repo,
    encoding: 'utf8',
    env: {
      PATH: process.env.PATH,
      EVENT: 'pull_request',
      PR_BASE: git('rev-parse', 'base'),
      PR_HEAD: git('rev-parse', 'HEAD'),
      ...(typeof extraEnv === 'function' ? extraEnv() : extraEnv),
    },
  });
  return Object.fromEntries(
    output
      .trim()
      .split('\n')
      .map((line) => line.split('=')),
  );
}

const only = (...names) =>
  Object.fromEntries(['frontend', 'backend', 'tooling'].map((n) => [n, String(names.includes(n))]));

before(() => {
  repo = mkdtempSync(join(tmpdir(), 'areas-'));
  git('init', '-q');
  writeFileSync(join(repo, 'README.md'), 'base\n');
  git('add', '-A');
  git('-c', 'user.name=t', '-c', 'user.email=t@t', 'commit', '-q', '-m', 'base');
  git('tag', 'base');
});

after(() => rmSync(repo, { recursive: true, force: true }));

test('documentation only runs nothing', () => {
  assert.deepEqual(areasFor(['docs/05-desarrollo/guide.md', 'README.md']), only());
});

test('a frontend change runs the frontend only', () => {
  assert.deepEqual(areasFor(['frontend/src/app/app.ts']), only('frontend'));
});

test('a backend change runs the backend only', () => {
  assert.deepEqual(areasFor(['backend/app/Models/User.php']), only('backend'));
});

test('the API contract in docs/api is tested by the backend', () => {
  assert.deepEqual(areasFor(['docs/api/openapi.json']), only('backend'));
});

test('tooling files run the tooling tests', () => {
  assert.deepEqual(areasFor(['tools/deploy/deploy.sh']), only('tooling'));
  assert.deepEqual(areasFor(['package.json']), only('tooling'));
});

test('a change to the CI itself runs everything', () => {
  assert.deepEqual(areasFor(['.github/workflows/ci.yml']), only('frontend', 'backend', 'tooling'));
});

test('mixed changes run each affected part, and docs do not hide code', () => {
  assert.deepEqual(
    areasFor(['docs/a.md', 'frontend/x.ts', 'backend/y.php']),
    only('frontend', 'backend'),
  );
});

test('a new branch (no previous commit) runs everything', () => {
  const zeros = '0'.repeat(40);
  const areas = areasFor(['docs/a.md'], { EVENT: 'push', PUSH_BEFORE: zeros, PUSH_HEAD: 'HEAD' });
  assert.deepEqual(areas, only('frontend', 'backend', 'tooling'));
});

test('a push is compared with the commit before it', () => {
  const before = git('rev-parse', 'base');
  const areas = areasFor(['frontend/x.ts'], () => ({
    EVENT: 'push',
    PUSH_BEFORE: before,
    PUSH_HEAD: git('rev-parse', 'HEAD'),
  }));
  assert.deepEqual(areas, only('frontend'));
});
