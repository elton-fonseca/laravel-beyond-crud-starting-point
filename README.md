# Laravel starting point

This project is a starting point for new Laravel Applications. It builds on the Laravel React starter kit and provides authentication, account settings, and a structure for adding business features.

## Tech stack

| Area | Stack |
| --- | --- |
| Backend | PHP 8.4, Laravel 13, Fortify 1.45, Composer 2 |
| Frontend | Inertia 3, React 19, TypeScript 5.9, Tailwind CSS 4, shadcn/ui |
| Build and routing | Vite+ 1.8 (Vite 8), Laravel Wayfinder 0.1 for typed routes |
| Local runtime | Docker Compose, Apache, Node.js 24, SQLite |

## Implemented features

- Fortify authentication with registration, login, email verification, password reset, two-factor authentication with recovery codes, and passkeys.
- Admin dashboard for verified users, plus profile editing, account deletion, password changes, and appearance settings.
- A `GET /example` route that shows how a controller calls a domain action through `execute()`.

## Architecture and project structure

The project groups code by business concept, validates structured input in data objects, and puts business logic in actions so controllers stay small. These conventions are inspired by Spatie's book. [Laravel Beyond CRUD](https://laravel-beyond-crud.com/)

| Path | Purpose |
| --- | --- |
| `src/App/` | Application layer with admin routes, controllers, Fortify adapters, and a scaffold for API routes |
| `src/Domain/` | Business logic grouped by domain, with actions, data objects, and models |
| `src/Support/` | Shared infrastructure such as global middleware |
| `resources/js/` | Inertia pages, React components, and layouts |
| `database/` | Migrations, factories, and seeders |
| `tests/App/` and `tests/Domain/` | Pest tests that mirror the application and domain layers |

The project skill documents where code belongs and how to write and test it. [laravel-best-practices-beyond-crud](.agents/skills/laravel-best-practices-beyond-crud/SKILL.md)

## Spatie packages

| Direct dependency | Locked version | Purpose |
| --- | --- | --- |
| `spatie/laravel-data` | 4.23.1 | Typed data objects and validation |
| `spatie/laravel-model-states` | 2.14.3 | Model states and transitions |
| `spatie/laravel-query-builder` | 7.3.11 | Filtering and sorting Eloquent queries from HTTP requests |
| `spatie/laravel-queueable-action` | 2.17.1 | Running actions on a queue |
| `spatie/laravel-view-models` | 1.6.2 | Preparing data for views |

## Run with Docker

From this directory, start the app and open <http://localhost:8086>.

```sh
docker compose up -d --build
```

The entrypoint installs missing dependencies, sets up `.env` and the app key, runs migrations, and builds missing frontend assets. The bind mount keeps the SQLite database, `.env`, and storage across rebuilds. Verification and password reset emails go to `storage/logs/laravel.log` by default.

From the repository root, use `docker compose -f laravel-admin-v2/docker-compose.yml up -d --build`. The v1 admin can run alongside it on port `8084`.

## Quality checks

Run the PHP quality checks in the Docker container.

```sh
docker compose exec --user www-data app composer verify
```

`composer verify` runs Pint, Larastan (PHPStan level 9), Rector in dry-run mode, and Pest 5. It requires at least 80% code coverage and an 80% mutation score. Docker provides PCOV for coverage. The mutation script excludes selected starter-kit files and service providers.

`composer ci:check` runs Vite+ formatting and lint checks, TypeScript checks, and `composer test` for PHP formatting, static analysis, Rector, and the Pest suite.

## Laravel Boost for Codex

Laravel Boost provides project guidelines, skills, and an MCP server for Codex. The local `.codex/config.toml` runs `php artisan boost:mcp` via `docker exec -i` in the `laravel` container. Restore the Docker command if `boost:install` or `boost:update` rewrites it. [AGENTS.md](AGENTS.md)
