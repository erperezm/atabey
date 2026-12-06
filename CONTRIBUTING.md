# Contributing

## Setup

```bash
npm install        # installs the Git hooks (husky) and the release tooling
```

## Commits

Every commit follows [Conventional Commits](https://www.conventionalcommits.org/):

```text
<type>(<scope>): <summary>

<optional body>
```

- Types: `feat`, `fix`, `perf`, `refactor`, `docs`, `test`, `build`, `ci`, `chore`, `style`, `revert`.
- Put the story id in the summary or the body: `feat(inventory): add stock transfers (ATB-7.3)`.
- `!` after the type or a `BREAKING CHANGE:` footer marks a breaking change (major version).
- The header is at most 100 characters, written in English, imperative mood.
- A commit message never credits a co-author or mentions an AI assistant; the hook rejects it.

Two Git hooks run on every commit:

| Hook         | What it does                                                                                          |
| ------------ | ----------------------------------------------------------------------------------------------------- |
| `pre-commit` | Formats and lints the staged files (Prettier and ESLint for `frontend/`, Laravel Pint for `backend/`) |
| `commit-msg` | Validates the message with commitlint (`commitlint.config.mjs`)                                       |

Branches are named `<type>/atb-<epic>.<n>-<short-description>`, for example `feat/atb-7.3-stock-transfers`.

## Continuous integration

Every pull request runs `.github/workflows/ci.yml`:

| Job             | What it checks                                                                      |
| --------------- | ----------------------------------------------------------------------------------- |
| Commit messages | Every commit of the PR passes commitlint                                            |
| Frontend        | ESLint, Prettier, unit tests (Vitest), production build                             |
| Backend         | Laravel Pint, PHPStan with Larastan (level 6), PHPUnit on MariaDB 10.11 and PHP 8.4 |
| End-to-end      | Playwright in Chromium (desktop and mobile)                                         |
| Package build   | Production build of the app and the API without dev dependencies                    |

Team rule: a pull request is merged only when every job is green. To make GitHub enforce it, enable branch protection on `main` (Settings, Branches) and require these checks, if the repository plan includes it.

Run the end-to-end tests locally with `npm run e2e` inside `frontend/` (it starts the dev server by itself).

## Versions and changelog

The project uses [Semantic Versioning](https://semver.org/). One command decides the next version from the commits since the last tag, updates `CHANGELOG.md`, bumps `package.json`, commits and tags:

```bash
npm run release:dry-run   # shows what would happen
npm run release           # does it
```

`feat` raises the minor version, `fix` the patch version, a breaking change the major version. Before `1.0.0`, breaking changes raise the minor version.

## Checking the tooling

```bash
npm run test:tooling      # tests of the commit rules
```
