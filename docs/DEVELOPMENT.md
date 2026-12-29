# Development

Snapshot date: 2026-12-14. Read this with [PROJECT.md](PROJECT.md), [ARCHITECTURE.md](ARCHITECTURE.md), [DATABASE.md](DATABASE.md), [BUSINESS-RULES.md](BUSINESS-RULES.md), [MODULES.md](MODULES.md), and [CURRENT-STATUS.md](CURRENT-STATUS.md) before changing behavior.

## Owner rules (stated 2026-12-14)

The application is in production.

1. Do not redesign existing behavior without approval.
2. Do not change database structures without approval.
3. Preserve existing business logic.
4. Make the smallest change that solves the task.
5. Do not overwrite production configuration or commit secrets.
6. Analyze the current implementation before editing.
7. For each task: analyze, explain, write a plan, wait for approval, then implement, build, test, and report files changed, database impact, risks, tests, and deploy needs.
8. Do not deploy to production unless the owner explicitly asks.

## Coding standards

- PHP follows Laravel layout. Format with Pint (`./vendor/bin/pint`) on touched PHP files only.
- Vue pages use `<script setup>` and Tailwind utility classes already used on that page. Match the surrounding page rather than introducing a new design system.
- User-facing strings are Bosnian/Croatian/Serbian. Keep existing wording.
- Names in code are mixed:
  - URLs and newer PHP: snake or kebab (`risk_items`, `/treca-lica`)
  - Older tables and columns: Pascal or mixed (`Funkcija`, `OrderNumber`, `UserId`)
  - Controllers: English class names, Bosnian route URLs
- Do not rename columns, routes, or funkcija strings as a cleanup.
- Do not add a repository layer, a new frontend framework, or a new auth package.

## Where to put a change

| Change | Place |
|---|---|
| New page in an existing module | Controller method + `Inertia::render` + Vue page + route inside the existing middleware group |
| Calculation used in more than one place | `app/Services`, called from the controller |
| Mail | `app/Mail` and a job if the current module already queues mail |
| Schema | a new migration only after approval. Never edit a migration that has already run on production. |
| Authorization | `adminOrFunkcije` on the route, plus a controller check if the route is currently only `auth` |

## Testing

- `composer test` or `php artisan test`. PHPUnit 11. Database is in-memory SQLite (`phpunit.xml`), so MySQL-only SQL will fail or hide bugs.
- Feature tests exist for risk, third parties, overtime approval, and sick-leave access, plus Jetstream auth stubs.
- There is no browser test suite in the repo. UI changes need a manual pass on the affected route, including the empty and forbidden cases.
- Do not point tests at the production database.

## Commands developers use

- `composer dev` starts the PHP server, queue listener, log tail, and Vite together.
- `npm run build` refreshes `public/build`.
- `php artisan schedule:list` shows cron definitions. It does not prove the server cron is installed.
- `php artisan app:doctor` prints a diagnostic. It can send mail or ping the queue when flags are passed. Do not run those flags against production casually.

## Instructions for the next developer

- Search `routes/web.php` for the URL before creating a second route.
- Read the service before changing šihterica hours, overtime balance, risk rating, or third-party entry status.
- A funkcija name in a route is an exact match. Copy it from an existing route or from `funkcije`, including diacritics.
- `isadmin` bypasses funkcija lists. Test with a non-admin user.
- Git history on `main` is behind the working tree for risk, third parties, and some HR edits. Do not assume `main` is what is running locally.
- The Laravel `README.md` is not project documentation. These `docs/` files are.

## Approval checklist to include in a plan

- Files to touch
- Whether a migration is required (default: no)
- Which funkcija can use the change
- What could break in šihterica, passes, orders, or scans
- How it will be tested
- Whether `npm run build` and a queue restart are required
