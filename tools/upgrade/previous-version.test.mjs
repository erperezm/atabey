import assert from 'node:assert/strict';
import { test } from 'node:test';

import { pickPreviousTag } from './previous-version.mjs';

test('takes the newest release tag', () => {
  assert.equal(pickPreviousTag(['v1.1.0', 'v1.0.1', 'v1.0.0'], []), 'v1.1.0');
});

test('skips the tag that points at the code being tested', () => {
  assert.equal(pickPreviousTag(['v1.1.0', 'v1.0.1', 'v1.0.0'], ['v1.1.0']), 'v1.0.1');
});

test('ignores tags that are not releases', () => {
  assert.equal(pickPreviousTag(['nightly', 'v1.0.0-rc.1', 'v0.9.0', 'foo'], []), 'v0.9.0');
});

test('is null when there is no earlier release', () => {
  assert.equal(pickPreviousTag([], []), null);
  assert.equal(pickPreviousTag(['v1.0.0'], ['v1.0.0']), null);
});
