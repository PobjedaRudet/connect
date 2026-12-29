# Deployment

Snapshot date: 2026-12-14. This repository does not contain a deploy script, a Forge/Envoyer config, a Docker Compose file, or a GitHub Actions workflow for this app (Sail is a dev dependency only). The production procedure is **UNKNOWN**. Do not deploy from an agent session unless the owner explicitly asks.

See [PROJECT.md](PROJECT.md), [SECURITY.md](SECURITY.md).

## Environments

| | Local (from composer script) | Tests | Production |
|---|---|---|---|
| How it starts | `composer dev` (serve, queue:listen, pail, vite) | `composer test` / `php artisan test` | **UNKNOWN** |
| PHP | 8.2+ | 8.2+ | **UNKNOWN** (must be 8.2+) |
| Database | `DB_*` or sqlite default | sqlite `:memory:` | **UNKNOWN**, previously described as MySQL |
| Front end | `npm run dev` | not required for PHPUnit | `npm run build` then the `public/build` output |
| Queue | `queue:listen` in the dev script | `sync` | a long-running worker is required if queue is not `sync` |
| Scheduler | not started by `composer dev` | — | OS cron must run `php artisan schedule:run` every minute |

WAMP is the developer machine path (`C:\wamp64\www\connect`). That is not evidence of the production OS. Production was described in past operations as a Linux host under `public_html/connect`. Confirm before copying commands.

## Configuration requirements

Set these in the server environment. Do not commit values. `.env.example` is **not in the repository**.

Required for a Laravel boot, names only:

- `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL`, `APP_TIMEZONE`
- `DB_CONNECTION` and the matching `DB_*` fields
- `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`
- `MAIL_MAILER` and the matching mail settings (order approval and pass mails)
- `FILESYSTEM_DISK` if uploads are used (profile photos via Jetstream)

`APP_DEBUG` must be false in production. `APP_KEY` must stay stable or sessions and signed URLs break.

After a config change on the server: `php artisan config:clear` (and `config:cache` only if that is already the production practice). Caching a config that points at the wrong database is a production incident. Do not cache config from a developer machine.

## Background services

Jobs in `app/Jobs`:

- `SendPassCreatedEmailJob`
- `SendLateArrivalApprovalEmailJob`
- `SendEarlyDepartureApprovalEmailJob`
- `SendThirdPartyEmergencyRequestEmailJob`
- `QueuePing` (used by the `app:doctor` command)

Order mails are queued with `Mail::queue` inside `ApprovalController` as well. If nothing runs the queue, those messages stay in the `jobs` table (when `QUEUE_CONNECTION=database`).

Do not start `queue:work` from a cron line that launches a new worker every minute. One supervised worker is the intended pattern. The exact supervisor config is **UNKNOWN**.

## Scheduled tasks

Defined in `routes/console.php`. They run only if cron calls `schedule:run`.

| Command | Schedule in code | Purpose |
|---|---|---|
| `app:send-upcoming-exams-mail` | day 3 of month, 07:54 | exam reminder mail |
| `app:send-third-party-expiry-mail` | day 3 of month, 08:00 | third-party training/announcement expiry |
| `app:send-exams-next-month-mail` | day 30 of month, 12:57 | next-month exams (skipped in months without day 30) |
| `app:close-stale-passes` | every minute | close open passes at end of shift |

Other commands present but not scheduled: `app:recompute-pass-durations` (`RecomputePassDurations`), `app:doctor`, `inspire`, `NoviTest`, `TestSchedule`. Do not run recompute commands on production without approval and a backup.

## Release checklist (when a deploy is requested)

1. Backup the database. The backup tool is **UNKNOWN**.
2. Deploy code. Do not overwrite the server `.env`.
3. `composer install --no-dev` on the server (dev packages include Faker, Sail, Pail).
4. `npm ci` and `npm run build` if Vue/CSS changed. `public/build` in git can be stale relative to `resources/js`.
5. `php artisan migrate --force` only after the migration was approved. This project forbids unapproved schema changes.
6. Restart PHP and the queue worker so opcache and workers load the new code.
7. Confirm cron still runs `schedule:run`.
8. Smoke-test login, one HR page, one order page, and `GET /up`.

## What not to do

- Do not point a local `.env` at the production database to "try" a migration.
- Do not run `migrate:fresh`, `db:seed` of users, or `db:wipe` against production.
- Do not commit `public/build` changes that were not produced by the same commit as the Vue change, or the next deploy will mix versions. Prefer building on the server or committing both together on purpose.
