/**
 * Picks the version to upgrade from: the newest release tag (v1.2.3) that is not the code
 * being tested. When the test runs on a tag, that tag points at HEAD and is skipped.
 *
 * @param {string[]} tagsNewestFirst every tag of the repository, newest first (`git tag --sort=-v:refname`)
 * @param {string[]} tagsAtHead      the tags that point at the commit being tested
 * @returns {string | null} the tag, or null when there is no earlier release
 */
export function pickPreviousTag(tagsNewestFirst, tagsAtHead) {
  const release = /^v\d+\.\d+\.\d+$/;
  const current = new Set(tagsAtHead);
  return tagsNewestFirst.find((tag) => release.test(tag) && !current.has(tag)) ?? null;
}
