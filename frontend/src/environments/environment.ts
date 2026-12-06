/**
 * Runtime settings shared by every build.
 *
 * Both URLs are relative on purpose, without a leading slash:
 * - The Angular app and the API are served from the same origin (public_html), so the Sanctum
 *   cookie session and CSRF protection work without CORS.
 * - The browser resolves them against `<base href>`, so the app also works when it is
 *   installed in a sub-folder (for example `/atabey/`).
 * In development, `proxy.conf.json` forwards `/api` and `/sanctum` to the Laravel server.
 */
export const environment = {
  /** Prefix of every REST endpoint. */
  apiBaseUrl: 'api',
  /** Endpoint that sets the XSRF-TOKEN cookie (Laravel Sanctum, SPA mode). */
  csrfCookieUrl: 'sanctum/csrf-cookie',
} as const;
