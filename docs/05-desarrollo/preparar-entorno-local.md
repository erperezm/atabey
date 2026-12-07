# Local development setup

How to run Atabey on your own machine with sample data (ATB-0.11).

## Prerequisites

- PHP 8.4 with the extensions Laravel needs (`mbstring`, `pdo_mysql`, `bcmath`, `intl`, `xml`, `curl`, `zip`) and Composer 2.
- MariaDB 10.11.
- Node.js (current LTS) and npm.

## Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Create the database and user that `.env` points to (defaults: database `atabey`, user `atabey`), then set `DB_PASSWORD`:

```sql
CREATE DATABASE atabey CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'atabey'@'localhost' IDENTIFIED BY 'change-me';
GRANT ALL ON atabey.* TO 'atabey'@'localhost';
```

Create the tables and load the sample data, then start the API on port 8000:

```bash
php artisan migrate --seed
php artisan serve
```

`migrate:fresh --seed` rebuilds everything from scratch. The seeder can also run on its own (`php artisan db:seed --class=DemoSeeder`) and never duplicates data.

## Frontend

```bash
cd frontend
npm ci
npm start
```

Open <http://localhost:4200>. The dev server forwards `/api` and `/sanctum` to `http://localhost:8000` (`frontend/proxy.conf.json`), so cookies work as in production.

## Sample data

Two independent projects, so project isolation can be checked by hand. Every user signs in with the password `password`.

| User                                                                                | Role                                                |
| ----------------------------------------------------------------------------------- | --------------------------------------------------- |
| `platform@atabey.test`                                                              | Platform administrator, belongs to no project       |
| `admin.cibao@atabey.test`, `operator.cibao@atabey.test`, `viewer.cibao@atabey.test` | Admin, operator, viewer of _Agroquímicos del Cibao_ |
| `admin.taina@atabey.test`, `operator.taina@atabey.test`, `viewer.taina@atabey.test` | Admin, operator, viewer of _Abonos Orgánicos Taína_ |
| `multi@atabey.test`                                                                 | Admin in Cibao, viewer in Taína                     |

The seeder refuses to run in production, because of the shared password. Products, batches and expiry dates will be added to it by the stories that create those tables.

## Tests

```bash
cd backend && composer test        # PHPUnit
cd frontend && npm test            # Vitest
cd frontend && npm run e2e         # Playwright
npm run test:tooling               # repository tooling (from the root)
```
