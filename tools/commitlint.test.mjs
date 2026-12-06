import assert from 'node:assert/strict';
import { test } from 'node:test';

import lint from '@commitlint/lint';
import load from '@commitlint/load';

const config = await load(
  {},
  { file: new URL('../commitlint.config.mjs', import.meta.url).pathname },
);

async function check(message) {
  return lint(message, config.rules, {
    parserOpts: config.parserPreset?.parserOpts,
    plugins: config.plugins,
  });
}

const accepted = [
  'feat(inventory): add stock transfers (ATB-7.3)',
  'fix: round totals half up',
  'chore: initialize repository',
  'feat(frontend)!: replace the session store\n\nBREAKING CHANGE: the old store is removed.',
  'docs: explain the cPanel package\n\nRefs ATB-0.7',
];

const rejectedForFormat = [
  'added stock transfers',
  'Feat: capitalised type',
  'feat: ',
  'update stuff',
  'feat(inventory): ' + 'x'.repeat(100),
];

const rejectedForAttribution = [
  'feat: add login\n\nCo-Authored-By: Someone <someone@example.com>',
  'feat: add login\n\nco-authored-by: Someone <someone@example.com>',
  'feat: add login\n\nGenerated with an assistant',
  'feat: add login\n\nWritten by Claude',
  'fix: typo\n\nCreated with the help of Anthropic tooling',
  'feat: add login\n\nChatGPT suggested this',
  'feat: add login (AI assistant)',
];

for (const message of accepted) {
  test(`accepts: ${message.split('\n')[0]}`, async () => {
    const result = await check(message);
    assert.equal(result.valid, true, JSON.stringify(result.errors));
  });
}

for (const message of rejectedForFormat) {
  test(`rejects bad format: ${message.slice(0, 40)}`, async () => {
    assert.equal((await check(message)).valid, false);
  });
}

for (const message of rejectedForAttribution) {
  test(`rejects attribution: ${message.replaceAll('\n', ' ').slice(0, 50)}`, async () => {
    const result = await check(message);
    assert.equal(result.valid, false);
    assert.ok(
      result.errors.some((error) => error.name === 'no-attribution'),
      'the no-attribution rule must be the one that fails',
    );
  });
}
