# Current status

Snapshot date: 2026-12-14. "Completed" means the code path exists and is wired to a route. It does not mean it was tested on production in this session.

See [MODULES.md](MODULES.md), [BUSINESS-RULES.md](BUSINESS-RULES.md).

## Completed in source

- Login and profile (Jetstream/Fortify), admin flag, funkcija middleware.
- Production orders: form, details, duplicate, Word export, approval chain, email notify, mobile Sanctum API.
- Customers, products, sales reports with Chart.js JSON.
- Production planning pages, Gantt, holidays, link order to plan.
- HR employees, šihterica, manual edits with audit, shifts, mass day status, passes, pass summary, auto pass approval, annual leave decisions and usage, sick leave, overtime list, approval, and usage.
- Building RFID scan and gate RFID scan.
- PPZ exams, control exams, Word report, scheduled mails.
- Risk module: years, items, matrix, department access, report, Word, approve and revert.
- Third parties: companies, announcements, people, vehicles, training, visits, emergency entry, Excel export, settings, expiry mail.
- Gate comparison page and HR correction of comparison rows.

## Partial or inconsistent

- **Prodaja vs Radnik vs menus.** Create-order routes allow `Prodaja` and `Šef Komercijale`. The sales dashboard sends `Prodaja` to `/odobrenja/moja`, which does not allow `Prodaja`. The production layout still checks for `Radnik`. See [BUSINESS-RULES.md](BUSINESS-RULES.md).
- **Home dashboard cards** for IT, Finansije, and Proizvodnja are `wip: true` in `Dashboard.vue`. Proizvodnja planning exists at `/planiranje/proizvodnja` but the home card does not link there.
- **`Order` model** is empty. `production_orders` is the live order table.
- **`pages` / `funkcija_page`** exist as a migration. Runtime use was not found in the route file.
- **Spatie roles** are installed and not used as the page gate.
- **`bossOrAdmin`** is registered and not referenced in `routes/web.php` at the time of this snapshot.
- **`CheckFunkcija` import** in `bootstrap/app.php` has no class file.
- **Comments vs code** on exam schedule (comment says day 1 at midnight; code says day 3 at 07:54) and on order-create routes (comment says Radnik; middleware says Prodaja).
- **Risk and third-party migrations from December 2026** are in the tree. Whether they have been migrated on production is **UNKNOWN**.
- **Working tree** at the start of the documentation conversation had uncommitted edits (šihterica, department, gate migration, layouts, dashboard, routes, Vite config) plus newer risk and third-party files. Git `main` history does not describe the working tree. Re-check `git status` before any commit.

## Known defects visible in code

- Funkcija `Prodaja` cannot open the Nalozi card target (`/odobrenja/moja`).
- Funkcija `Radnik` cannot open `/prodaja/dashboard` (middleware is `Prodaja` and `Direktor Proizvodnje` only).
- Unauthenticated routes listed in [SECURITY.md](SECURITY.md) (scans, many exam routes, `/productslist`).
- Order mutation routes only require a logged-in user.
- `monthlyOn(30, ...)` skips months that have fewer than 30 days.

No open bug tracker file exists in the repository. Older defects that were fixed in git (šihterica hours, gate offline time, overtime approval) are not re-listed as open.

## Technical debt

- Authorization is copied as funkcija strings on each route. One renamed funkcija requires a route edit and a database update.
- Large controllers (`ApprovalController`, `SihtericaController`, `ProductionOrderController`) mix HTTP, mail, and rules.
- Two attendance models (`Attendance` and `AttendanceRecord`). New work should use the one the šihterica already uses (`AttendanceRecord`) unless a task is about the old resource.
- Committed `public/build` can diverge from `resources/js`. After a merge that touches it, run `npm run build` instead of resolving conflicts by hand. A mixed `manifest.json` breaks every page (2026-12-29).
- PHPUnit covers risk, third parties, overtime approval, and sick-leave access. It does not cover šihterica hour math, the approval chain, or gate scans.
- Breeze is in `require-dev` while the app uses Jetstream. Dead dependency unless something still includes Breeze stubs.
- `README.md` is the Laravel skeleton text.

## Pending work

No `TODO.md` or issue list is in the repo. Pending product decisions that the code itself exposes:

- Which funkcija may open Prodaja and which may create orders (Radnik, Prodaja, or both).
- Whether terminal and exam APIs must require a token.
- Whether WIP home cards should stay hidden.
- Production migrate status for December 2026 risk and third-party tables.

## Limitations

- Single-company app. No tenant id.
- No offline UI. Terminal offline scans are a server endpoint, not a local app in this repo.
- Reports are operational (orders, exams, visits), not financial statements.
- Language of the UI is Bosnian/Croatian/Serbian. Do not translate labels as part of an unrelated fix.
