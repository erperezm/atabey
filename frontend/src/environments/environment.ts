/**
 * Runtime settings shared by every build.
 *
 * Both URLs are relative on purpose: the Angular app and the API are served from the same
 * origin (public_html), so the Sanctum cookie session and CSRF protection work without CORS.
 * In development, `proxy.conf.json` forwards these paths to the Laravel server.
 */
export const environment = {
  /** Prefix of every REST endpoint. */
  apiBaseUrl: '/api',
  /** Endpoint that sets the XSRF-TOKEN cookie (Laravel Sanctum, SPA mode). */
  csrfCookieUrl: '/sanctum/csrf-cookie',
} as const;
