# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project status

This is a fresh Laravel skeleton (app name "Garments") — no domain code has been written yet. `app/` only contains the default `User` model, base `Controller`, and `AppServiceProvider`; `routes/web.php` only serves the stock `welcome` view. There are no established architectural conventions to follow yet, so when adding the first real features, keep the structure conventional (standard Laravel skeleton dirs) unless the user directs otherwise. Once real patterns emerge, prefer running the `infer-conventions` skill to record them rather than guessing.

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