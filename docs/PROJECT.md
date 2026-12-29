# Project

Snapshot date: 2026-12-14. Written from the source tree at `C:\wamp64\www\connect`. This is not a copy of the production database or of `.env`. Where the source does not say something, it is marked **UNKNOWN**.

Related: [ARCHITECTURE.md](ARCHITECTURE.md), [MODULES.md](MODULES.md), [DATABASE.md](DATABASE.md), [CURRENT-STATUS.md](CURRENT-STATUS.md).

## Purpose

Pobjeda-Rudet Connect is an internal web application for Pobjeda-Rudet. It is not a public marketing site. Signed-in users work by job function (`users.funkcija`) and by an admin flag (`isadmin` / `is_admin`).

The application covers:

- production orders (nalozi za proizvodnju), their approval chain, customers, products, and sales reports
- production planning (plans, Gantt, holidays)
- HR: employees, shifts, attendance (šihterica), passes (izlaznice), annual leave, sick leave, overtime
- occupational safety (PPZ / ZNR): medical exams
- gate movement (kapija) compared with attendance
- yearly risk assessment (procjena rizika)
- third parties on site (treća lica): companies, announcements, trainings, visits, emergency entry

The root `README.md` is the default Laravel framework readme. It does not describe this business application.

## Main functions

| Area | What a user can do in code |
|---|---|
| Home | Sector cards on `/` (`resources/js/Pages/Dashboard.vue`). Some cards are marked work in progress (IT, Finansije, Proizvodnja). |
| Prodaja | Dashboard, customers, products, reports, and links into orders. |
| Nalozi | Create and edit production orders, send them for approval, approve or reject, export Word. |
| Planiranje | Plans, Gantt, link an order to a plan item, holidays. |
| HR | Employee records, šihterica, passes, leave, overtime approval and usage. |
| PPZ | Exam lists, control exams, Word report, scheduled reminder mails. |
| Kapija | Scan log and comparison of gate vs building attendance. |
| Rizici | Open a year, enter risks, approve the year, download a Word form. |
| Treća lica | Register companies and people, announce visits, train, record entry and exit, emergency entry. |
| Admin | Admin home and šihterica audit log. |

## Technologies

From `composer.json` and `package.json`:

- PHP `^8.2`
- Laravel `^12.0`
- Inertia Laravel `^2.0` and `@inertiajs/vue3` `^2.0`
- Vue `^3.4`
- Vite `^6.2` and `laravel-vite-plugin`
- Tailwind CSS `^3.2` (devDependencies also include `@tailwindcss/vite` `^4`)
- Axios, Chart.js
- Laravel Jetstream `^5.3`, Fortify (via Jetstream), Sanctum `^4.0`
- Spatie Laravel Permission `^6.21`
- Ziggy `^2.0` (named Laravel routes in Vue)
- PhpSpreadsheet `^5.7`, PHPWord `^1.4`
- Doctrine DBAL `^4.2`
- Dev: PHPUnit 11, Pint, Sail, Pail, Faker, Breeze (installed; the running UI is Inertia/Jetstream, not a separate Breeze app), `laramint/laravel-brain`

There is no repository layer. Controllers talk to Eloquent models and to `app/Services`.

## Project structure

```
app/Http/Controllers   web and API controllers, grouped by HR, Rizici, TrecaLica, Api, Admin
app/Http/Middleware    AdminOrFunkcije, AdminOnly, BossOrAdmin, EnsureRiskDepartmentAccess
app/Models             Eloquent models
app/Services           attendance, overtime, leave, gate, risk rating, third-party status
app/Jobs               queued mail jobs
app/Mail               mailable classes
app/Console/Commands   scheduled and manual artisan commands
resources/js/Pages     Inertia Vue pages
resources/js/Layouts   AppLayout, ProductionAppLayout, and others
routes/web.php         browser routes
routes/api.php         JSON and terminal routes
routes/console.php     scheduler and ad-hoc artisan commands
routes/auth.php        Fortify/Jetstream auth routes
database/migrations    schema changes (source of truth in git, not the live server)
tests/Feature          PHPUnit feature tests for some modules
public/build           committed Vite build
```

## External dependencies

Runtime services the code expects (drivers come from environment variables; values are not copied here):

- a SQL database (`DB_CONNECTION`, default in `config/database.php` is `sqlite` if unset)
- a queue (`QUEUE_CONNECTION`; `composer.json` script `dev` runs `queue:listen`)
- mail (`MAIL_*`; several jobs send mail)
- a session and cache store
- RFID terminals that POST to `/api/scan`, `/api/offline-scan`, and `/api/gate-scan`

Production host, cron user, and queue supervisor are **UNKNOWN** from this tree. Historical chat noted a host name `connect.pobjeda.com`. That name is not verified from source in this snapshot.

## Local run

`composer.json` script `dev` starts, together:

- `php artisan serve`
- `php artisan queue:listen --tries=1`
- `php artisan pail`
- `npm run dev`

Tests use in-memory SQLite (`phpunit.xml`). That is not the production database.
