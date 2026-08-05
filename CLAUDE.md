# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project status

This app is being built out step by step into a complete **Garments ERP System** (production/inventory/orders/etc. for a garments business). `app/` currently only contains the default `User` model, base `Controller`, and `AppServiceProvider`; `routes/web.php` only serves the stock `welcome` view — treat this as the starting skeleton, not the final shape. There are no established architectural conventions yet, so keep the first modules conventional (standard Laravel skeleton dirs) unless directed otherwise. Once real patterns emerge across a few modules, run the `infer-conventions` skill to record them instead of guessing.

## Standing engineering directives (always apply, no need to be reminded)

These apply to every page, form, component, and report built in this app, without being restated per task.

- **Mobile-friendly, always.** Every screen (pages, forms, tables, reports, modals) must be responsive and usable on small screens by default — not as a follow-up pass. Use Tailwind's responsive variants and test the layout mentally (or in-browser) at mobile widths before considering a UI task done. Prefer patterns that degrade gracefully (stacked layouts, horizontally-scrollable tables in an `overflow-x-auto` wrapper, `flux:table` responsive behavior) over desktop-only grids.
- **Livewire + Flux + Blaze, always.** Build interactive UI as Livewire components using Flux UI (`<flux:*>`) components first, falling back to plain Blade only when no Flux equivalent exists. New anonymous Blade components go through Blaze compilation (`Blaze::optimize()` in `AppServiceProvider::boot()` — wire this up as part of the first real feature, see `blaze-optimize` skill). Don't reach for another frontend stack (React/Vue/Inertia) for this app.
- **Data security by default.** Every form and query enforces authorization (policies/gates) and validation (Form Requests or Livewire validation) — never trust client input. Use mass-assignment protection (`$fillable`/`$guarded`), parameterized queries via Eloquent/Query Builder (never raw string-interpolated SQL), encrypt or hash sensitive fields (e.g. financial, personal identity data common in ERP systems) at rest where appropriate, and scope every query to the authenticated user's tenant/role — an ERP holds business-sensitive data (costs, wages, supplier terms, customer pricing) so authorization gaps are treated as high-severity. See the `laravel-best-practices` skill's `security.md` and `validation.md` rules.
- **Optimize database queries.** Eager-load relationships to avoid N+1 queries, add indexes for columns used in `WHERE`/`JOIN`/`ORDER BY` in migrations, paginate any list/report that can grow, and prefer `select()`-ing only needed columns on hot paths. Check the `db-performance.md` and `advanced-queries.md` rules before shipping a query-heavy feature (dashboards, reports).
- **Fast UI load.** Keep Livewire payloads lean (avoid dumping large collections into public properties), use `wire:loading`/skeletons for perceived performance, lazy-load or defer heavy components, and rely on Blaze compilation for component render speed. Cache expensive, infrequently-changing reads (see `caching.md`) rather than recomputing them per request.
- **Industry best practices throughout.** Follow the bundled `laravel-best-practices` skill's rule index (architecture, eloquent, migrations, testing, error-handling, etc.) for every change, not just UI-facing ones. When a rule file is relevant to the concern being touched, read it before writing code.

## Stack

- **Laravel 13** (PHP ^8.3), SQLite is available for tests but the app itself runs on **MySQL** (`DB_DATABASE=garments`, see `.env`)
- **Livewire 4** + **Flux UI** (free edition) for interactive components
- **livewire/blaze** for compiling anonymous Blade components — already required in `composer.json`, not yet wired up in `AppServiceProvider::boot()`
- **Tailwind CSS v4** (CSS-first config via `@theme` in `resources/css/app.css`, no `tailwind.config.js`) with Vite (`laravel-vite-plugin`)
- **Laravel Boost** (dev dependency) provides the MCP tools/skills used by AI agents in this repo — `search-docs` for version-accurate framework/package docs, `record-rule` for persisting discovered conventions to `.ai/rules`

## Commands

Composer scripts (see `composer.json`) are the source of truth:

```bash
# One-time setup (install deps, copy .env, generate key, migrate, build assets)
composer run setup

# Local dev — runs server, queue listener, log tailing (pail), and vite concurrently
composer run dev

# Run the full test suite (clears config cache first)
composer run test
# equivalent to:
php artisan test

# Run a single test
php artisan test --filter=testMethodName
php artisan test tests/Feature/ExampleTest.php

# Frontend build
npm run dev     # vite dev server
npm run build    # production build

# Code style (Pint is a dev dependency)
vendor/bin/pint
```

Tests run against in-memory SQLite (`phpunit.xml` overrides `DB_CONNECTION`/`DB_DATABASE`), array cache/session, and `sync` queue — no external services needed to run the suite.

## Livewire component conventions

Livewire 4 defaults to **single-file components (SFC)** created under `resources/views/components/⚡name.blade.php` (the ⚡ prefix is the v4 default, configurable via `config/livewire.php` `make_command.emoji`). Before creating a new component, check for an established format in this codebase (SFC, MFC via `--mfc`, or class-based via `--class`) — none exists yet, so SFC is the reasonable default:

```bash
php artisan make:livewire create-post              # SFC (default)
php artisan make:livewire pages::create-post        # full-page SFC
php artisan make:livewire create-post --mfc         # multi-file
php artisan make:livewire create-post --class        # class-based (v3 style)
```

Full-page components are registered with `Route::livewire(...)`, not `Route::get(...)->view(...)`.

## Skills available in this repo

`.claude/skills/` (mirrored under `.junie/skills/`) ships several Boost-provided skills — invoke them instead of improvising when the task matches:

- **laravel-best-practices** — index of rule files (architecture, eloquent, validation, security, migrations, testing, etc.) to consult when writing/reviewing Laravel code
- **livewire-development** — Livewire 4 component creation, directives, testing patterns
- **fluxui-development** — using `<flux:*>` components (free edition: avatar, badge, button, card, modal, table, etc. — no Pro components)
- **tailwindcss-development** — Tailwind v4 syntax and conventions
- **blaze-optimize** — configuring/optimizing Blaze compilation of anonymous Blade components
- **infer-conventions** — sweep the codebase and record actual conventions as path-scoped rules once real code exists

Use Boost's `search-docs` MCP tool for version-accurate API details on any installed package rather than relying on training data.