# Architecture

Snapshot date: 2026-12-14. See [PROJECT.md](PROJECT.md), [API.md](API.md), [SECURITY.md](SECURITY.md).

## Shape

Monolithic Laravel application. The browser UI is Vue 3 mounted by Inertia. The same Laravel process also exposes JSON routes used by Vue (`axios`) and by RFID terminals.

```
Browser (Vue + Inertia + Axios)
        |  session cookie (web) or Sanctum token (api/v1)
Laravel routes (web.php, api.php)
        |  middleware: auth, adminOrFunkcije, adminOnly, riskDepartment, signed, throttle
Controllers
        |  some business rules live here, some in Services
Eloquent models  -->  SQL database
Jobs / Mail      -->  queue worker
Scheduler        -->  artisan commands (cron must call schedule:run; that cron is UNKNOWN)
```

There is no separate frontend server and no API gateway in this repository.

## Frontend and backend

- Inertia pages live in `resources/js/Pages`. Controllers return `Inertia::render('Folder/Page', $props)`.
- Ziggy exposes named routes to Vue as `route('name')`.
- Some pages also call URLs with Axios (`/approvals/pending`, report JSON, šihterica actions). Those URLs are ordinary Laravel routes, some under `/api` inside `web.php` (session auth) and some in `routes/api.php` (stateless / Sanctum, depending on the route).
- Layouts: `AppLayout.vue` is the general shell. `ProductionAppLayout.vue` is the sales/orders shell. Risk and third-party pages use their own navigation components (`RiziciNav.vue` and the third-party pages).
- A compiled bundle is committed under `public/build`. Source of truth for UI changes is `resources/js`. Serving only the committed build without `npm run build` shows the last compiled UI, which can lag behind Vue source.

## Layers

| Layer | Where | Role |
|---|---|---|
| Routes | `routes/web.php`, `routes/api.php`, `routes/auth.php` | URL, middleware, Inertia page or controller |
| Controllers | `app/Http/Controllers` | HTTP, validation, queries, some workflow |
| Services | `app/Services` | Calculations and processes reused by controllers and commands |
| Models | `app/Models` | Tables, relations, a few accessors |
| Jobs | `app/Jobs` | Queue mail |
| Mail | `app/Mail` | Message content |
| Commands | `app/Console/Commands` | Scheduled and manual tasks |
| Middleware | `app/Http/Middleware` | Authz after login |

**Repositories are not used.** Do not introduce a repository layer as part of a small change.

`app/Models/Order.php` is an empty Eloquent model. Production orders use `ProductionOrder`, table `production_orders`. Whether the `orders` table from migration `2025_07_09_104545_create_orders_table.php` is still used is **UNKNOWN** (the model has no relations or fillable list).

## Middleware and authentication

Registered in `bootstrap/app.php`:

| Alias | Class | Behavior |
|---|---|---|
| `adminOrFunkcije` | `AdminOrFunkcije` | Guest is sent to login. If `users.isadmin` is set, the request passes. Otherwise `users.funkcija` must be in the comma-separated list on the route. Empty list means only admins pass. |
| `adminOnly` | `AdminOnly` | `isadmin` or `is_admin` only. |
| `bossOrAdmin` | `BossOrAdmin` | Admin, or `funkcija` containing `šef`, `sef`, or `direktor` (case-insensitive). |
| `riskDepartment` | `EnsureRiskDepartmentAccess` | Department-level read/write for risk entry. See [MODULES.md](MODULES.md). |

`bootstrap/app.php` imports `CheckFunkcija`, but that class is not aliased and there is no `app/Http/Middleware/CheckFunkcija.php`. The import is unused.

Web stack also appends `HandleInertiaRequests` and preloaded-asset link headers.

Auth stack is Jetstream + Fortify: session login, profile, two-factor columns on `users`, Sanctum personal tokens. `User` uses Spatie `HasRoles`. Day-to-day page access in `routes/web.php` is the `funkcija` string plus `isadmin`, not Spatie role checks. How many Spatie roles exist in the database is **UNKNOWN**.

Inertia 403 responses are turned into a redirect back (or to `/`) with a flash `error`, instead of a full error page (`bootstrap/app.php`).

## Design patterns in use

- Middleware gate per route group (`adminOrFunkcije:Name,Name`).
- Service objects for non-trivial calculations (`RiskRating`, `AttendanceService`, `OvertimeService`, `AnnualLeaveService`, `GateService`, `GateComparisonService`, `ThirdPartyStatusService`, `RiskAccess`, `SihtericaAuditLogger`).
- Signed URLs for email actions (`signed` middleware) on order approval links and pass-approval links.
- Queued mail via jobs (`ShouldQueue` mailables / dedicated jobs).
- Eloquent relations for ownership (order → details, approvals, partner, user).

Not used as a project-wide pattern: repositories, domain events for every write, a single policy class per model. Some controllers authorize inline. Do not assume a policy exists because a model exists.

## Important split: web session vs API

- Browser pages and most `/api/...` routes declared in `web.php` use the session (`auth`).
- `routes/api.php` prefix is `/api` (Laravel default). Mobile order/approval API is `/api/v1` with Sanctum.
- Terminal scans (`/api/scan`, `/api/offline-scan`, `/api/gate-scan`) are throttled and do not use `auth:sanctum` in the route file. See [SECURITY.md](SECURITY.md).
