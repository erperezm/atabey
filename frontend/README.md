# Atabey frontend

Angular single-page application: standalone components, signals, PrimeNG, Vitest.
Translations (Transloco) arrive in ATB-0.4.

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
