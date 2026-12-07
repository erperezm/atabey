# Signing in, profile and language

Story ATB-1.1. Sign-in uses Laravel Sanctum in SPA mode: the browser holds a session cookie, and the app never stores a token or a password.

## Flow

1. The Angular app calls `GET /sanctum/csrf-cookie` (the `Session` service does it before every login).
2. `POST /api/login` with `email` and `password`. On success the session id is regenerated and the user is answered (`UserResource`: id, name, email, platform admin flag, last project, projects with the role in each).
3. `GET /api/user` answers the same resource for a live session, or 401. Guards call it once per page load.
4. `POST /api/logout` ends the session (invalidates it and rotates the CSRF token). It answers 204.

## Rules

- **Lockout:** 5 failed attempts within 1 minute for the same email and IP answer 429 until the minute passes. A success clears the counter.
- **One message:** unknown email, wrong password and deactivated account all answer the same text, so the API does not reveal which emails exist.
- **Deactivated users** (`users.is_active = false`) cannot sign in. Deactivating from the screen arrives with ATB-2.5.
- **Last project:** opening a project (`GET /api/projects/{project}`) stores `users.last_project_id`; the login answer returns it. The Angular app will open it once projects have screens (ATB-2.3); until then it goes to the page the person asked for, or home.
- Messages are translated by `Accept-Language` (`backend/lang/{en,es}/auth.php`).

## Frontend

- `core/auth/session.ts` mirrors who is signed in; `core/auth/guards.ts` has `authGuard`, `guestGuard` and `platformAdminGuard`.
- A 401 on a request made while signed in sends the person to `/login?returnUrl=…`. Only same-site paths are accepted as `returnUrl`.
- Tests: `backend/tests/Feature/Auth/LoginTest.php`, the Vitest specs next to each file, and `frontend/e2e/login.e2e.ts`.

## Profile and language (ATB-1.2)

- `PATCH /api/profile` changes the signed-in user's own `name` and `language` (`en` or `es`, from `config('atabey.locales')`). Only the fields sent change. Email, activation and the platform admin flag cannot be changed here. It answers the same `UserResource`, which now includes `language` (null until the user picks one).
- The language is stored in `users.language`, so it follows the person to any device. When it is null the app keeps following the browser.
- Angular: the `/profile` screen ("My profile") edits both; the top bar language switch also saves the choice when someone is signed in. `Shell` applies the saved language whenever the signed-in user changes.
- Tests: `backend/tests/Feature/Auth/ProfileTest.php`, `profile-page.spec.ts`, the switcher and shell specs, and `frontend/e2e/profile.e2e.ts`.

## Change password (ATB-1.3)

- `PUT /api/profile/password` with `current_password`, `password` and `password_confirmation`. The current password must be right, the new one needs at least 8 characters, must match its confirmation and must differ from the current one. Answers 204.
- **Other sessions end.** The new hash is recorded in the session that made the change, and the `session.password` middleware (`EndSessionsWithOldPassword`, Laravel's `AuthenticateSession` pinned to the `web` guard) signs out every other session of that user still carrying the old hash. It runs on every authenticated API route. Sessions are stored in the database in production, so this works across devices.
- Spanish validation messages live in `backend/lang/es/validation.php`; a rule missing there falls back to English, so add it when a new rule is used.
- Angular: the "Change password" section of `/profile` (`PasswordForm`). Tests: `PasswordTest`, `password-form.spec.ts`, `session.spec.ts` and `e2e/profile.e2e.ts`.

## Password reset by email (ATB-1.4)

- `POST /api/forgot-password` with `email` always answers 204, whether or not the email belongs to a user, so it cannot be used to find out who has an account. Deactivated users get no link. Limited to 5 requests per minute per address.
- The email holds a link to `<APP_URL>/reset-password?token=…&email=…`. It works once and expires after 60 minutes (`auth.passwords.users.expire`). The text is sent in the language of the request (`backend/lang/{en,es}/mail.php`).
- `POST /api/reset-password` with `token`, `email`, `password` and `password_confirmation` (at least 8 characters). A wrong, used or expired token answers 422 on `email`. A successful reset changes the remember token and password hash, so every session still open ends.
- **Needs outgoing email.** Put the cPanel SMTP account in the core's `.env`: `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` (`smtps` for port 465, empty for 587 with STARTTLS) and `MAIL_FROM_ADDRESS`. `APP_URL` must be the public address of the app, because the link is built from it. With the default `MAIL_MAILER=log` emails are only written to the log.
- Angular: "Forgot your password?" on the sign-in screen, `/forgot-password` and `/reset-password`. Tests: `PasswordResetTest`, the page and service specs, and `e2e/password-reset.e2e.ts`.
