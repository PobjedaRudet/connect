# API and integrations

Snapshot date: 2026-12-14. Base URL is the application origin. Laravel mounts `routes/api.php` at `/api`. Routes in `routes/web.php` keep the path written there (including paths that start with `/api`).

Formats: JSON for API controllers, Inertia JSON for page visits (`X-Inertia`), file downloads for Word (`PhpWord`) and Excel (`PhpSpreadsheet`).

See [SECURITY.md](SECURITY.md), [ARCHITECTURE.md](ARCHITECTURE.md).

## Authentication mechanisms

| Mechanism | Where |
|---|---|
| Session cookie (Fortify login) | Web routes, `auth` middleware |
| Sanctum token | `/api/user`, `/api/v1/*` except login |
| Signed URL | Order approval email links, late-arrival / pass email approval, third-party emergency email decision |
| None in the route definition | `/api/scan`, `/api/offline-scan`, `/api/gate-scan`, `/api/status`, `GET /productslist`, and several pregledi routes in `api.php` |

Throttle alias `throttle:api` is on v1 and on the scan groups. Rate numbers are the framework default unless `AppServiceProvider` or `RouteServiceProvider` overrides them. No custom limiter was found in the files read for this snapshot. **UNKNOWN** if `AppServiceProvider` changes `RateLimiter`.

## Mobile / orders API (`routes/api.php`)

| Method | Path | Auth | Controller |
|---|---|---|---|
| POST | `/api/v1/auth/login` | throttle | `Api\AuthController@login` |
| POST | `/api/v1/auth/logout` | sanctum | `Api\AuthController@logout` |
| GET | `/api/v1/auth/me` | sanctum | `Api\AuthController@me` |
| GET | `/api/v1/approvals/pending` | sanctum | `ApprovalController@pendingApi` |
| POST | `/api/v1/approvals/{approval}/approve` | sanctum | `ApprovalController@approve` |
| POST | `/api/v1/approvals/{approval}/reject` | sanctum | `ApprovalController@reject` |
| POST | `/api/v1/approvals/bulk-approve` | sanctum | `ApprovalController@bulkApprove` |
| POST | `/api/v1/orders/{order}/approve-one-up` | sanctum | `ApprovalController@approveOneUp` |
| GET | `/api/v1/orders` | sanctum | `OrdersApiController@index` |
| GET | `/api/v1/orders/{order}` | sanctum | `OrdersApiController@show` |
| POST | `/api/v1/orders` | sanctum | `ProductionOrderController@store` |
| POST | `/api/v1/orders/{order}/void` | sanctum | `ProductionOrderController@destroy` |
| POST | `/api/v1/orders/send-for-approval` | sanctum | `ApprovalController@sendForApproval` |

`OrdersApiController` limits a `Radnik` to their own orders. Other funkcije: read the controller before assuming they see every order.

## Terminals

| Method | Path | Body (validated) | Effect |
|---|---|---|---|
| POST | `/api/scan` | `rfid_code` required, `terminal_id` optional | `AttendanceService::processScan` (building terminal: check-in, check-out, pass) |
| POST | `/api/offline-scan` | see `EmployeeAttendanceController@offlineScan` | Offline building scans |
| POST | `/api/gate-scan` | `rfid_code`, optional `terminal_id` | `GateService::processScan` (gate only, does not calculate work hours) |
| GET | `/api/status` | — | `{ "status": "API server is running" }` |

No shared secret is checked in these controllers. See security notes.

## Exams and employees (`routes/api.php`, mostly without `auth` on the route)

| Method | Path | Notes |
|---|---|---|
| PUT | `/api/pregledi/{id}` | update exam |
| DELETE | `/api/pregledi/{id}` | delete exam |
| GET | `/api/user` | sanctum, current user |
| GET | `/api/employee/{id}` | numeric id |
| POST | `/api/attendance` | `AttendanceController@store` |
| GET | `/api/pregledi` | list after update |
| POST | `/api/pregledi/azuriraj` | bulk update |
| GET | `/api/pregledi/kontrolni` | control exams |
| POST | `/api/kontrolni-pregledi` | create |
| PUT | `/api/kontrolni-pregledi/{id}` | update |
| GET | `/api/employee/{id}/pregledi` | all exams for employee |
| GET | `/api/kontrolni-pregledi/by-pregledi?ids=` | control exams for exam ids |
| GET | `/api/ppz-izvjestaj-pregledi` | report JSON |
| POST | `/api/ppz-izvjestaj-pregledi-word` | Word download |
| GET | `/api/radnici-po-redosljedu` | report order |
| PUT | `/api/employees/{id}/active` | active flag |
| PUT | `/api/employees/{id}/invalidnost` | disability flag |

These routes do not show `auth` in `routes/api.php`. Confirm `bootstrap` API middleware and any controller checks before exposing the host. This is a migration risk.

## Web routes that return JSON or files

Session auth, inside the relevant module middleware:

- Report charts: `GET /api/izvjestaji/kupci|proizvodi|mjesecni|godisnji`
- Annual leave: `GET /api/godisnji/balance`, `working-days`, `decisions`, `balance-details`, `balance-all`, `balance-summary`, `balance-summary-details`
- Overtime balance: `GET /api/prekovremeni/balance?employee_id&usage_date&minutes_requested`
- Order detail JSON: `GET /api/productionorders/{order}` (group is only `auth`, not a funkcija list)
- Product lists: `GET /productslist` (**no auth**), and with auth: `/getCeOznaka`, `/getOrderNumber`, `/productslistBihnel`, `/productslistPSED`, `/productslistMSED`, `/productslistBK6`, `/productslistBK8`, `Route::resource('products')`
- Pending approval count used by the layout: `GET /approvals/pending?summary=1`
- Word: production order export `GET /productionorders/{order}/export-word`; risk form `GET /rizici/{id}/obrazac.docx`; exam report POST above
- Excel: third-party visit export `GET /treca-lica/posjete/export`; šihterica export exists in the HR UI (see `SihtericaController` for the route method actually used)

## Signed email endpoints (`web.php`)

| Name | Path |
|---|---|
| `approvals.email.direct` | `GET /approvals/email/direct` |
| `approvals.email.open` | `GET /approvals/email/open` |
| `late.arrival.approval` | `GET /late-arrival-approval/{pass}` |
| `pass.email.approval` | `GET /pass-email-approval/{pass}` |
| `treca-lica.hitni.email` | `GET /treca-lica/hitni/{emergencyRequest}/email/{decision}` (also behind PPZ auth group) |

## External systems

| System | Direction | Evidence |
|---|---|---|
| RFID terminals (building) | inbound HTTP | `/api/scan`, `/api/offline-scan` |
| RFID terminals (gate) | inbound HTTP | `/api/gate-scan` |
| SMTP or other mail transport | outbound | `app/Mail/*`, queue |
| Mobile client | inbound Sanctum | `/api/v1` comment says "mobile app" |
| Bihnel / PSED / MSED / BK6 / BK8 product lists | inbound HTTP | product list routes. Remote system that calls them is **UNKNOWN** |

No payment gateway, no SAP/ERP client, and no webhook receiver were found.

## Health

Laravel health route: `GET /up` (`bootstrap/app.php`). Separate from `GET /api/status`.
