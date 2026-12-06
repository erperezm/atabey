import { existsSync } from 'node:fs';
import { relative } from 'node:path';

/** Paths are relative to the repository root so each tool runs from its own folder. */
const inFolder = (folder, files) => files.map((file) => relative(folder, file));
const quote = (files) => files.map((file) => `"${file}"`).join(' ');

export default {
  // Frontend: format, then lint what ESLint understands.
  'frontend/**/*.{ts,html,scss,css,json,md}': (files) => [
    `sh -c 'cd frontend && npx --no-install prettier --write ${quote(inFolder('frontend', files))}'`,
  ],
  'frontend/**/*.{ts,html}': (files) => [
    `sh -c 'cd frontend && npx --no-install eslint ${quote(inFolder('frontend', files))}'`,
  ],
  // Backend: Laravel Pint, only when Composer dependencies are installed.
  'backend/**/*.php': (files) =>
    existsSync('backend/vendor/bin/pint')
      ? [`sh -c 'cd backend && vendor/bin/pint ${quote(inFolder('backend', files))}'`]
      : [],
  // Docs and tooling files.
  '*.{md,json,mjs}': (files) => [`npx --no-install prettier --check ${quote(files)}`],
};
