# Security

Snapshot date: 2026-12-14. This is a code review of the tree, not a penetration test. See [API.md](API.md), [BUSINESS-RULES.md](BUSINESS-RULES.md).

## Authentication

- Browser: Laravel Fortify via Jetstream. Login, password reset, email verification routes come from `routes/auth.php`. Two-factor columns exist on `User` (`TwoFactorAuthenticatable`). Whether users are required to enable 2FA is **UNKNOWN**.
- Registration route exists in the Fortify stack. A commit message says registration was protected (`Zaštićena registracija`). The current Fortify config was not copied here. Confirm `config/fortify.php` feature flags before assuming the public can register.
- API v1: Sanctum personal access token from `POST /api/v1/auth/login`.
- Passwords are cast as `hashed` on `User`. Hidden from serialization: password, remember token, two-factor secret and recovery codes.

## Authorization

Primary control is `adminOrFunkcije` (exact `funkcija` or admin). Secondary:

- `adminOnly` for `/admin` and šihterica audit
- `riskDepartment:read|write` for `/rizici/odjel-unos/...`
- nested `adminOrFunkcije` inside HR for sector pages, and a further nest for Šef HR (mass day status, shift assignment)
- controller checks (for example order visibility for Radnik on the mobile API)

`isadmin` is a full bypass of funkcija lists. Both `isadmin` and `is_admin` count.

Spatie Permission is on the User model. It is not the mechanism used in `routes/web.php`. Do not assume a Spatie role and a `funkcija` stay in sync.

## Data protection

- Do not commit `.env`. This documentation must not contain passwords, API tokens, or connection strings.
- `User` hides password and two-factor material.
- Šihterica edits are audited (`sihterica_audit_logs`) for the manual paths that call `SihtericaAuditLogger`. Other modules do not share that audit trail.
- Employee medical data (`pregledi`) is personal data. Several exam routes in `routes/api.php` have no `auth` middleware on the route.

## Findings to treat as open risks

These are visible in source. They are not ranked by exploitability on the live network.

1. **Terminal scans are unauthenticated.** `POST /api/scan`, `/api/offline-scan`, and `/api/gate-scan` validate an RFID code and optional terminal id, then write attendance or gate logs. Protection in the route file is `throttle:api` only. Anyone who can reach the host can submit an RFID value.
2. **Exam and employee JSON routes in `routes/api.php` have no `auth` middleware** (list in [API.md](API.md)). They return or change medical and employee flags.
3. **`GET /productslist` has no auth.** Other product lists require `auth`.
4. **Production-order CRUD under `/productionorders` requires only `auth`.** Any logged-in user who knows the URL can hit show, update, delete, and Word export, regardless of funkcija. The HTML pages that link there are funkcija-gated. The HTTP routes are not.
5. **`GET /kapija/data` is inside the `auth` group without `adminOrFunkcije`.** `/kapija` and `/kapija/poredjenje` are funkcija-gated. The data route is not.
6. **Signed mail links approve or classify passes.** Signature expiry is Laravel's default unless the URL generator sets `expires`. Emergency email comment says 12 hours. Late-arrival expiry: read `LateArrivalApprovalController` / the `URL::signedRoute` call before changing it. A leaked link is a capability until it expires.
7. **Admin bypass** means a compromised admin account can open every `adminOrFunkcije` page.
8. **Inertia 403 is a flash redirect,** which is good for UX and does not hide the fact that the route was forbidden. It does not replace missing middleware.
9. **Funkcija string is authorization.** Mass assignment includes `funkcija`, `isadmin`, and `is_admin` on `User::$fillable`. Any controller that runs `User::create($request->all())` or `fill` from request data could let a user change their own role. Profile update must be checked before a change. This was not fully traced in this snapshot: **verify `ProfileController` and Fortify user update actions.**

## Secrets

- Application key, database password, mail password, and Sanctum token pepper live only in environment / `users` tokens.
- RFID values are identifiers stored on employees. They are not passwords, but they open scan endpoints.
- Do not paste `.env` or a production dump into chat or into `docs/`.

## Session and queue

Historical incident (July 2026, not re-verified on the server): database session and cache drivers contributed to `Too many connections`, and `queue:work` started from cron on every run multiplied workers. Current production `SESSION_DRIVER`, `CACHE_STORE`, and `QUEUE_CONNECTION` are **UNKNOWN**. Code supports whatever Laravel drivers are configured.
