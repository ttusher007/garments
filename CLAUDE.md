# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project status

This app is being built out step by step into a complete **Garments ERP System** (production/inventory/orders/etc. for a garments business). Built so far:

- **Accounting module** — branches, homegrown roles/permissions ACL, chart of accounts (master groups → account groups → per-branch ledgers), balanced vouchers (receipt/payment/contra/journal), and financial reports (P&L, balance sheet, trial balance, day book, ledger statement).
- **Production module (Phase 1)** — masters (buyers, styles, own units + subcontract factories in `production_units`, configurable `production_stages`), sales orders with items (three modalities: own / sewing_sub / complete_sub), daily production entry on the unique grain (date, unit, order item, stage) with good/reject/missing qty, progress & order-WIP reports, and dashboard widgets (today by unit, month day-by-day matrix).
- **Procurement & inventory (Phase 2)** — suppliers, raw-material `items` (yarn/fabric/accessories…), purchase orders with printable PO (`po-print` page + `print:hidden` layout chrome), stock entry (receipt against PO with auto status roll-forward via `InventoryService::refreshPoStatus`, issue with stock guard, signed adjustments), stock summary / item-movement ledger reports (`InventoryReportService`).
- **Shipment (Phase 3)** — delivery challans per sales order with printable challan; ship qty capped at finished-goods stock (good qty at the `is_finished_goods` stage — Packing — minus already shipped); finished-goods stock report.
- **Order costing (Phase 4)** — `OrderCostingService` gross-margin view per order: shipped revenue (challan qty × USD price × `sales_orders.usd_rate`), material cost (issues tagged to the order × weighted-avg receipt rate — PO receipts are NOT costed directly to avoid double counting), subcontract cost (order rate × "Subcontract Receipt" stage good qty, FG-stage fallback). Permission `order-costing.reports` is separate because margins are sensitive. Admin seeder password now comes from `SEED_ADMIN_PASSWORD` env on first creation only.

Established conventions (follow these): Livewire 4 SFC pages under `resources/views/pages/` registered via `Route::livewire()` where the **route name doubles as the permission name** (seeded in `DatabaseSeeder`, checked by the `acl` middleware + `authorizePage()` in `mount()`); reusable component behavior as traits in `app/Livewire/Concerns/`; write/read service split in `app/Services` (e.g. `JournalService`/`AccountingReportService`, `ProductionEntryService`/`ProductionReportService`); CRUD list pages modeled on `pages/⚡branches.blade.php`; dynamic line-grid forms modeled on `pages/journals/⚡form.blade.php`. Note: SFCs compile to the global namespace — do not `use` global classes like `RuntimeException` in frontmatter, and fully-qualify model constants referenced in the template section.

- **Accounting auto-posting (Phase 5)** — `AccountingIntegrationService` + `settings` key/value table + Integration Settings page (permission `integration.settings`). When enabled: PO stock receipts post Dr Purchases / Cr auto-created supplier party ledger (one voucher per receipt row, `source='stock-receipt'`, `source_id`=txn id); challans post Dr auto-created buyer ledger / Cr Sales at the order's usd_rate (`source='delivery-challan'`). Editing/deleting the source doc regenerates/removes its voucher; auto vouchers are edit-locked (existing `source !== 'manual'` guard). Direct receipts without a PO and challans without usd_rate are intentionally not posted.

- **Export docs & catalog (Phase 6)** — LCs (`lcs`, linked from sales orders and invoices), commercial invoices bundling un-invoiced challans (`delivery_challans.commercial_invoice_id`, value derived from challan items) with printable CI; own-brand support: `sales_orders.order_type` ('buyer'|'stock', buyer nullable — model `$attributes` defaults order_type), stock-order challans carry their own `buyer_id` (`DeliveryChallan::effectiveBuyer()` is the display/posting buyer everywhere); catalog masters `departments` (on styles, filterable) + unique `sizes`/`colors` managed on one `production/⚡catalog` page. Permissions: `catalog.manage`, `export-docs.manage`.

Not yet built (future phases): size/color order breakdowns (masters exist, not yet on order items), per-unit overhead allocation, payroll.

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
- **livewire/blaze** for compiling anonymous Blade components — wired up via `Blaze::optimize()` in `AppServiceProvider::boot()`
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