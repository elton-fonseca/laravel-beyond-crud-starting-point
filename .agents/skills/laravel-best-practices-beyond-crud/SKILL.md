---
name: laravel-best-practices-beyond-crud
description: "Apply this skill whenever writing, reviewing, or refactoring Laravel PHP code. It defines a domain-oriented architecture based on the book Laravel Beyond CRUD: data objects with validation (spatie/laravel-data), actions, thin Eloquent models with dedicated query builders and collections, model states and transitions, view models, HTTP query classes, and queueable actions. Use it when creating or modifying controllers, data objects, actions, models, migrations, policies, jobs, scheduled commands, events, notifications, mailables, and Eloquent queries, and when setting up a new Laravel project. Also triggers for N+1 and query performance issues, caching, authorization and security, validation, error handling, queues, routing, HTTP clients, testing, Laravel code reviews, and refactoring existing Laravel code."
license: MIT
metadata:
  author: laravel
  adapted-with: "Laravel Beyond CRUD (Brent Roose, Spatie)"
---

# Laravel best practices

Best practices for Laravel, organized as an index of rule files. Each rule file teaches what to do and why. The architecture follows *Laravel Beyond CRUD* (Spatie): when one of its rules conflicts with a general Laravel convention, the book's rule wins. For exact API syntax, verify with `search-docs`.

## Architecture at a glance

1. Business logic lives in `Domain\` (`src/Domain`). Code that exposes the domain (HTTP, console, queues) lives in `App\` (`src/App`). Generic helpers live in `Support\` (`src/Support`).
2. Group code by business concept, never by technical type, in both the domain and the application layer.
3. Structured input becomes a data object (`spatie/laravel-data`) that carries its own validation.
4. Business logic lives in actions that expose a single public `execute()` method.
5. Models only provide data: attributes, casts, relationships, and simple accessors.
6. Behavior that varies by state uses the state pattern, not `if`/`else`/`match`.
7. Controllers, jobs, commands, and listeners only coordinate: they take input, call actions, and return output.

**Never use:** repositories · a command bus (command + handler) · event-driven flows instead of actions · model observers or event closures in `booted()` · view composers · form requests for validation · associative arrays as contracts between layers · `__invoke()` or `handle()` on actions · business logic in jobs.

## Architecture first, then consistency

Before applying any rule, check what the application already does: sibling files, related classes, tests, and configuration. Within this architecture, follow the conventions the codebase already uses for anything this skill leaves open, and don't introduce a second way to do the same job.

The architecture itself is not optional. When a codebase predates it, introduce it incrementally: write new business logic as actions that receive data objects, place new files in the domain and application structure, and refactor code you touch when the change stays small. Don't add new code in a pattern this skill rejects, and don't refactor unrelated code in the same change. If a package this skill relies on is missing, propose installing it ([`rules/project-setup.md`](rules/project-setup.md)) instead of falling back to a rejected pattern.

## How to apply

1. Check the changed files, nearby code, project configuration, and relevant tests for established patterns. Deviate only for a correctness or security defect or to apply this architecture, and call the deviation out.
2. Map every affected concern to the rule index below. Read each mapped rule file before editing. Skip unrelated rule files.
3. Make the smallest coherent change that follows this architecture and the application's naming.
4. Verify version-sensitive APIs of Laravel and the Spatie packages for the installed versions with `search-docs`, or inspect the installed code in `vendor/` when `search-docs` is unavailable.
5. Run the narrowest relevant tests first, then the project's formatting and static-analysis checks when the change warrants them.
6. Re-read the diff against every mapped rule and the checklist at the end of this file before finishing.

## Feature workflow

1. Identify the domain and create `src/Domain/<Domain>` if it doesn't exist ([architecture](rules/architecture.md)).
2. Model the input as a data object with its validation ([validation](rules/validation.md)).
3. Write the action, composing existing actions ([architecture](rules/architecture.md)).
4. Adjust the model, query builder, and collection, and move state-dependent behavior into states ([eloquent](rules/eloquent.md), [collections](rules/collections.md)).
5. Expose the feature in its application module: controller, HTTP query class, view model ([routing](rules/routing.md), [blade-views](rules/blade-views.md)).
6. If it must run asynchronously, queue the action with `->onQueue()` ([queue-jobs](rules/queue-jobs.md)).
7. Write the tests ([testing](rules/testing.md)) and run the checklist below.

## Rule index

Cross-cutting changes often need more than one rule file.

| Concern | Read |
| --- | --- |
| New project: requirements, packages, directory scaffolding | [`rules/project-setup.md`](rules/project-setup.md) |
| Layers, file placement, domains, application modules, actions, contracts | [`rules/architecture.md`](rules/architecture.md) |
| Data objects and validation | [`rules/validation.md`](rules/validation.md) |
| Models, relationships, query builders, casts, states, enums | [`rules/eloquent.md`](rules/eloquent.md) |
| Query count, eager loading, indexes, large datasets | [`rules/db-performance.md`](rules/db-performance.md) |
| Subqueries, aggregates, complex ordering and query plans | [`rules/advanced-queries.md`](rules/advanced-queries.md) |
| Collections, custom collection classes, lazy iteration, bulk operations | [`rules/collections.md`](rules/collections.md) |
| Authentication, authorization, input safety, secrets, uploads | [`rules/security.md`](rules/security.md) |
| Controllers, route binding, resources, middleware, HTTP query classes | [`rules/routing.md`](rules/routing.md) |
| Blade views and view models | [`rules/blade-views.md`](rules/blade-views.md) |
| Schema changes, columns, foreign keys, indexes | [`rules/migrations.md`](rules/migrations.md) |
| Jobs, queueable actions, retries, uniqueness, batches, Horizon | [`rules/queue-jobs.md`](rules/queue-jobs.md) |
| Cache lifetime, invalidation, locks, memoization | [`rules/caching.md`](rules/caching.md) |
| Outbound requests, retries, timeouts, fakes | [`rules/http-client.md`](rules/http-client.md) |
| Exceptions, reporting, rendering, log context | [`rules/error-handling.md`](rules/error-handling.md) |
| Events, model events, subscribers, notifications | [`rules/events-notifications.md`](rules/events-notifications.md) |
| Mailables and mail assertions | [`rules/mail.md`](rules/mail.md) |
| Scheduled tasks and overlap protection | [`rules/scheduling.md`](rules/scheduling.md) |
| Environment values and application configuration | [`rules/config.md`](rules/config.md) |
| Tests: factories, data objects, actions, mocks, models | [`rules/testing.md`](rules/testing.md), plus the `testing-best-practices` skill if it is installed (this file wins on conflicts) |
| Naming, helpers, file boundaries, PHP style | [`rules/style.md`](rules/style.md) |

## Decision rules

- Prefer framework features, the packages in [`rules/project-setup.md`](rules/project-setup.md), and existing application abstractions over new helpers or dependencies.
- Put business logic in an action even when only one place uses it. Beyond that, avoid speculative abstractions: a little duplication is better than a premature abstraction, and abstractions follow functionality, not technical similarity.
- Keep database access out of Blade views: prepare data in the controller, a view model, or an HTTP query class. Prevent hidden N+1 queries across controllers, resources, view models, jobs, and serialization.
- `Domain\` never imports `App\`. `Support\` imports neither.

## Before finishing

- [ ] No business logic in controllers, jobs, commands, listeners, models, or view models.
- [ ] Structured input enters through a data object that carries its validation.
- [ ] Actions use the `Action` suffix, expose only `execute()`, receive dependencies through the constructor, and are not `final`.
- [ ] Models hold no calculations or side effects. Query logic lives in a query builder, collection chains in a collection class, and model events go through `$dispatchesEvents` and a subscriber.
- [ ] State-dependent behavior lives in state classes, and state changes go through transitions.
- [ ] Files are in the right place ([architecture](rules/architecture.md)), and `Domain\` does not import `App\`.
- [ ] Application code follows `src/App/<Application>/<Module>/<Layer>`.
- [ ] Tests cover data object validation, actions (setup → execute → assert), collections, query builders, and subscribers, with slow I/O mocked or faked.
- [ ] `php artisan test` and `vendor/bin/phpstan analyse` pass.
