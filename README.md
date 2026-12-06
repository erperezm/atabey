# Atabey Project Manager

Atabey Project Manager manages several independent projects (for example organic fertilizers and agrochemicals) on one platform: products and costs, expenses per batch or container, pricing, inventory with expiry dates, suppliers, customers, invoicing, accounts payable and receivable, and profitability. Data of one project never mixes with another.

The name comes from Atabey, the Taíno goddess of fertility and fresh water.

## Repository layout

| Folder      | Contents                                            |
| ----------- | --------------------------------------------------- |
| `frontend/` | Angular single-page application                     |
| `backend/`  | Laravel REST API (PHP 8.4, MariaDB)                 |
| `docs/`     | Documentation, see [docs/README.md](docs/README.md) |

## Stack

Angular, Laravel (PHP 8.4) with Sanctum, MariaDB 10.11, Transloco for translations (English by default, Spanish included). It is delivered as a ready-made package for shared cPanel hosting without SSH: see [docs/06-instalacion/paquete-cpanel.md](docs/06-instalacion/paquete-cpanel.md).

## Running it locally

Local setup instructions are added with the first runnable pieces (stories ATB-0.2 and ATB-0.3) and will live in `docs/05-desarrollo/`.

## Conventions

- Code, comments, commits and the base UI language are in English; the UI also ships a Spanish translation.
- [Conventional Commits](https://www.conventionalcommits.org/) and [Semantic Versioning](https://semver.org/), enforced by Git hooks. See [CONTRIBUTING.md](CONTRIBUTING.md).
- Each story is a vertical slice (database to UI) with unit, integration and end-to-end tests as needed.
- Follow the community conventions of each language and framework.
