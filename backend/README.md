# Atabey backend

Laravel 13 REST API on PHP 8.4 with Sanctum (SPA cookie session) and MariaDB 10.11.

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# create the database and user named in .env, then:
php artisan migrate
php artisan serve        # http://localhost:8000, the Angular dev server proxies to it
```

`GET /api/health` answers `{"status":"ok","version":"..."}`.

## Tests

Integration tests run against a real MariaDB, never SQLite. Create the test database once:

```sql
CREATE DATABASE atabey_test;
CREATE USER 'atabey'@'%' IDENTIFIED BY 'atabey';
GRANT ALL ON atabey_test.* TO 'atabey'@'%';
```

Connection settings live in `phpunit.xml` and can be overridden with environment variables.

| Command | What it does |
| --- | --- |
| `composer test` | PHPUnit (clears cached config first) |
| `composer lint` | Laravel Pint in check mode |
| `composer format` | Laravel Pint, fixes style |

## API errors and languages

Failures under `/api` return JSON `{"message": "..."}` with the right HTTP status (401, 403, 404, 405, 419, 429, 500).
The message language follows the `Accept-Language` header (`en` or `es`, English by default); texts live in
`lang/{en,es}/errors.php`. Validation errors keep Laravel's 422 format. In production a 500 never exposes internals.

## Layout

```text
app/Http/Controllers   Thin controllers
app/Http/Middleware    SetLocaleFromRequest
app/Support            ApiErrorResponder (translated JSON errors)
config/atabey.php      App version and supported languages
lang/{en,es}           API messages
```
