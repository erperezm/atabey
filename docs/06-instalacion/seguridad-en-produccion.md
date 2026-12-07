# Production security

What an installed Atabey does by default (ATB-0.13), and the few settings you can change.

| Measure          | What happens                                                                                                                                                                                                            |
| ---------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| HTTPS only       | The public `.htaccess` redirects `http://` to `https://`. Laravel also enforces it: page loads are redirected (301) and anything that writes data is refused with 426, so a password is never sent unencrypted.         |
| HSTS             | Secure responses tell the browser to use HTTPS only for a year.                                                                                                                                                         |
| Security headers | `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy` and `Permissions-Policy` on the Angular files (Apache) and on every API response (Laravel). The API also sends a strict `Content-Security-Policy`. |
| Secure cookies   | The installer writes `SESSION_SECURE_COOKIE=true` when the address is `https://`. Cookies are `HttpOnly` and `SameSite=Lax`.                                                                                            |
| Debug off        | The installer writes `APP_ENV=production` and `APP_DEBUG=false`; the code default is also off. Errors never show stack traces.                                                                                          |
| Rate limiting    | The API accepts 120 requests per minute per signed-in user (per IP address when signed out). Over the limit it answers 429. Sign-in gets a stricter limit in ATB-1.1.                                                   |
| Time zone        | `America/Santo_Domingo`, written by the installer and used as the default.                                                                                                                                              |

## Settings (`.env` in the core folder)

- `ATABEY_FORCE_HTTPS`: on by default when `APP_URL` starts with `https://` in production. Set `false` only while testing on a server without a certificate (also remove the three HTTPS lines in `.htaccess`).
- `TRUSTED_PROXIES`: only if a proxy or CDN (for example Cloudflare) terminates TLS in front of the server. A comma-separated list of addresses, or `*`. Without it, Laravel would see every request as plain HTTP behind the proxy.
- `ATABEY_API_RATE_LIMIT`: requests per minute, 120 by default.

After editing `.env`, delete `bootstrap/cache/config.php` from the core (cPanel File Manager) or run the web updater, so the change is read.

## Not done yet

A `Content-Security-Policy` for the Angular files: Angular inlines critical CSS, which needs a nonce first.
