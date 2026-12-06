# Atabey frontend

Angular single-page application: standalone components, signals, PrimeNG, Vitest.
Translations use Transloco (English by default, Spanish included).

## Commands

| Command                                   | What it does                                                                                        |
| ----------------------------------------- | --------------------------------------------------------------------------------------------------- |
| `npm install`                             | Install dependencies                                                                                |
| `npm start`                               | Dev server on http://localhost:4200, proxying `/api` and `/sanctum` to the Laravel API on port 8000 |
| `npm test`                                | Unit tests with Vitest (`npm test -- --watch=false` for a single run)                               |
| `npm run lint`                            | ESLint (angular-eslint)                                                                             |
| `npm run format` / `npm run format:check` | Prettier                                                                                            |
| `npm run build`                           | Production build into `dist/`                                                                       |

## Structure

```text
src/app/
  core/       Cross-cutting services: HTTP client, interceptors, notifications
  layout/     Application shell: top bar, side menu, content area
  features/   One folder per business feature (vertical slices)
```

## Talking to the API

All requests go through `ApiClient` (prefix `/api`). Authentication is Laravel Sanctum in SPA
mode: the browser keeps a session cookie, so no token is stored. Two interceptors handle it:

- `credentialsInterceptor` sends cookies with every request.
- `apiErrorInterceptor` reacts to 401 (session expired event), 403 (permission message) and
  419 (refreshes the CSRF cookie and replays the request once).

## Translations

- Dictionaries live in `public/i18n/en.json` and `public/i18n/es.json`; every UI text is a key, never a literal.
- Add a key to **both** files: `translations.spec.ts` fails when a key exists in only one language.
- Switch language with the `Language` service (`use('es')`); no page reload, and the choice is remembered in the browser.
- Numbers, currency and dates follow the language (`en-US` / `es-DO`) through the `transloco-locale` pipes (`translocoDecimal`, `translocoCurrency`, `translocoDate`).
- In tests import `translocoTesting` from `src/testing/transloco-testing.ts` to get the real dictionaries.
