# Laravel 13 Starter

This open-source starting point extends the Laravel React starter kit with a PHP and frontend quality pipeline and a coding-agent skill for domain-oriented Laravel development.

## Quality checks

- **Pint** checks PHP formatting.
- **Larastan** runs PHPStan at level 9 for static analysis.
- **Rector** checks for PHP and Laravel refactorings in dry-run mode.
- **Pest 5** runs the test suite, measures code coverage with PCOV, and checks whether tests catch deliberate code changes through mutation testing.
- **Vite+ and TypeScript** check frontend formatting, lint rules, and types.

`composer verify` runs the PHP checks and requires at least 80% code coverage and an 80% mutation score. Mutation testing targets covered code and excludes selected starter-kit files and service providers.

`composer ci:check` runs the frontend checks, PHP formatting, static analysis, Rector, and the Pest suite.

## Beyond CRUD skill

The `laravel-best-practices-beyond-crud` skill adapts Spatie's book into instructions for coding agents writing, reviewing, or refactoring Laravel PHP. It guides agents to group code by business domain, validate input in typed data objects, and put business logic in actions with an `execute()` method. Controllers, jobs, and commands call those actions. [Laravel Beyond CRUD](https://laravel-beyond-crud.com/)

The skill links to rules for file placement, Eloquent queries, model states, queues, and tests. [Read the project skill](.agents/skills/laravel-best-practices-beyond-crud/SKILL.md)

## Project structure

| Path | Purpose |
| --- | --- |
| `src/App/` | HTTP routes, controllers, adapters, and service providers |
| `src/Domain/` | Business logic grouped by domain, with actions, data objects, and models |
| `src/Support/` | Shared infrastructure such as global middleware |
| `resources/js/` | Inertia pages, React components, and layouts |
| `database/` | Migrations, factories, and seeders |
| `tests/App/` and `tests/Domain/` | Pest tests that mirror the application and domain layers |

## Tech stack

| Area | Stack |
| --- | --- |
| Backend | PHP 8.4, Laravel 13, Fortify 1.45, Composer 2 |
| Frontend | Inertia 3, React 19, TypeScript 5.9, Tailwind CSS 4, shadcn/ui |
| Build and routing | Vite+ 1.8 (Vite 8), Laravel Wayfinder 0.1 for typed routes |
| Local runtime | Docker Compose, Apache, Node.js 24, SQLite |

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

The entrypoint installs missing dependencies, sets up `.env` and the app key, runs migrations, and builds missing frontend assets. The bind mount keeps the SQLite database, `.env`, and storage across rebuilds.

Run the full PHP quality pipeline in the container.

```sh
docker compose exec --user www-data app composer verify
```

## Laravel Boost for Codex

Laravel Boost provides project guidelines, skills, and an MCP server for Codex. The local Codex configuration runs `php artisan boost:mcp` in the Docker container. Restore the Docker command if `boost:install` or `boost:update` rewrites it. [AGENTS.md](AGENTS.md)
