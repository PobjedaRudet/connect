# Database

Snapshot date: 2026-12-14. Schema described here comes from `database/migrations` and Eloquent models. The live server may have drifted. Extra objects that are not in migrations are **UNKNOWN**.

No `CREATE PROCEDURE` or `CREATE VIEW` exists in application PHP or SQL files in this repository. Stored procedures and views on the production server: **UNKNOWN**.

Default connection if `DB_CONNECTION` is unset: `sqlite` (`config/database.php`). Tests force `sqlite` memory (`phpunit.xml`). Production driver is **UNKNOWN** (do not read `.env` into docs). Historical operations used MySQL. Confirm on the server before changing migrations.

Related: [BUSINESS-RULES.md](BUSINESS-RULES.md), [MODULES.md](MODULES.md).

## Conventions

- Many older tables use mixed column names (`Funkcija`, `UserId`, `OrderNumber`) because they mirror existing forms. Newer modules (risk, third parties, gate) use snake_case.
- Foreign keys are declared in migrations where a migration says `constrained` or `foreignId`. If a relation exists only as an Eloquent method, the database might still lack the FK. Both are listed below as model relations. Confirm FKs on the server before assuming `ON DELETE` behavior.
- Several migrations in git history were deleted after they were applied (see git status from earlier work: late-pass and early-departure migrations removed from the tree). The production database may still contain those columns. **UNKNOWN** until `SHOW CREATE TABLE` is compared with current migrations.

## Tables and relations

### Identity and access

| Table | Model | Relations / notes |
|---|---|---|
| `users` | `User` | Jetstream/Fortify columns plus `funkcija`, `isadmin`, `is_admin`. `funkcija` belongs to `funkcije.Funkcija` (string, not an integer id). |
| `funkcije` | `Funkcija` | Lookup of function names and `Redosljed`. Seeded by `FunkcijeSeeder`. |
| `pages`, `funkcija_page` | `Page` | Migration `2025_10_24_170000_create_pages_and_funkcija_page.php`. How the app uses this pivot at runtime is **UNKNOWN** (routes use middleware lists, not this table). |
| Spatie permission tables | — | Package is installed (`HasRoles` on `User`). Table names follow Spatie defaults if migrated. Usage in controllers was not found as the main gate. **UNKNOWN** whether migrations were published and run. |
| `sessions`, `cache`, `jobs`, `password_reset_tokens`, personal access tokens | framework | Present if the matching Laravel migrations ran. |

`FunkcijeSeeder` inserts: Radnik, Šef Komercijale, Direktor Komercijale, Direktor Proizvodnje, Šef Operative, HR, PPZ, Prodaja, Proizvodnja, Informatika, Finansije, Zamjenik1, Zamjenik2. Other funkcija strings appear in routes (`Šef HR`, `IT`, `Kapija`, `Šef PPZ`, `Šef finansija`, `Šef službe za SZOI`) and are not all in that seeder. The live `funkcije` rows may be more than the seeder.

### Production orders

| Table | Model | Relations |
|---|---|---|
| `production_orders` | `ProductionOrder` | `hasMany` approvals (`order_id`), `hasMany` details, `belongsTo` partner, `belongsTo` user (`user_id`, called `creator` in code paths). |
| `production_order_details` | `ProductionOrderDetail` | `belongsTo` order, `belongsTo` product. |
| `approvals` | `Approval` | `belongsTo` order (`order_id`), user (`UserId`), funkcija (`Funkcija` string). |
| `partners` | `Partner` | Fillable: name, email, address, phone, type, oznaka, city, country. |
| `products` | `Product` | Fillable includes Naziv, SkraceniNaziv, JedinicaMjere, Code, CEMarkNumber, UNNumber, HazardClass, NumeraProizvoda, and other product-spec columns. |
| `production_plans` | `ProductionPlan` | `hasMany` items, `belongsTo` user `planned_by`. |
| `production_plan_items` | `ProductionPlanItem` | `belongsTo` plan, optional `belongsTo` production order. |
| `holidays` | `Holiday` | Used by planning. |
| `orders` | `Order` (empty class) | Migration exists. Application behavior: **UNKNOWN**. Do not treat it as `production_orders`. |

Indexes: `2025_10_24_200000_add_indexes_approvals_and_production_orders.php`, `2026_05_14_000001_add_performance_indexes.php`.

### HR and attendance

| Table | Model | Relations |
|---|---|---|
| `employees` | `Employee` | `dept` → `departments`, `radno_mjesto` → `radna_mjesta.radno_mjesto` (string match), exams, leave, sick leave, service periods. Primary key used by exams is `empID` in those relations, while other relations use `id`. Both keys exist; do not assume they are the same column. |
| `departments` | `Department` | shifts, employees (`dept`), risk items. |
| `shifts` | `Shift` | `belongsTo` department. |
| `radna_mjesta` | `RadnoMjesto` | employees. |
| `attendances` | `Attendance` | older attendance resource; `belongsTo` employee, `hasMany` leaves. |
| `attendance_records` | `AttendanceRecord` | šihterica rows: employee, shift. Terminal columns were split (`2026_03_13_000001`). |
| `attendance_day_statuses` | `AttendanceDayStatus` | per employee/day status, `created_by_user_id`. |
| `attendance_overtimes` | `AttendanceOvertime` | record, employee, approver, rejector, usage allocations. Approval columns added `2026_11_16_000001`. |
| `overtime_usages` | `OvertimeUsage` | employee, creator, allocations. |
| `overtime_usage_allocations` | `OvertimeUsageAllocation` | usage ↔ overtime row. |
| `passes` | `Pass` | employee, approved_by employee, approved_by_user_id. Pass-approver columns on employees: `2026_05_14_000002`. |
| `annual_leave_decisions` | `AnnualLeaveDecision` | employee, usages. Multiple parts: `2026_02_24_000004`. |
| `annual_leave_usages` | `AnnualLeaveUsage` | employee, decision, leave. |
| `employee_service_periods` | `EmployeeServicePeriod` | employee. |
| `sick_leaves` | `SickLeave` | employee, optional leave. |
| `leaves` | `Leave` | employee. |
| `sihterica_audit_logs` | `SihtericaAuditLog` | user, employee. |
| `pregledi` | `Pregledi` | employee via `employee_id` = `employees.empID`, has many control exams. |
| `kontrolni_pregledi` | `KontrolniPregledi` | `pregledi_id`. |
| `radnici_po_redosljedu` | `RadniciPoRedosljedu` | exam report order. |

### Gate

| Table | Model | Relations |
|---|---|---|
| `gate_logs` | `GateLog` | `belongsTo` employee. Migration `2026_09_15_000001_create_gate_logs_table.php` is modified in the working tree. An `offline` column and `direction` enum repair are mentioned by commit message `Migracija za gate_logs.offline...`. Confirm the actual columns on the server. |

### Risk

| Table | Model | Relations |
|---|---|---|
| `risk_assessments` | `RiskAssessment` | year (unique in the create-year validation), status draft/approved, prepared_by, approved_by, items. |
| `risk_items` | `RiskItem` | assessment, department, created_by. probability and impact 1–5. `rating` is written by `RiskRating`, not trusted from the client. |
| `risk_processes` | `RiskProcess` | department. |
| `risk_department_access` | `RiskDepartmentAccess` | user, department, granted_by. |

### Third parties

| Table | Model | Relations |
|---|---|---|
| `external_companies` | `ExternalCompany` | announcements, people, vehicles. |
| `third_parties` | `ThirdParty` | company, announcements (pivot `announcement_person`), trainings (pivot `third_party_training_person`), visits. Soft deletes are used (`withTrashed` on some relations). |
| `third_party_vehicles` | `ThirdPartyVehicle` | company, announcements (`announcement_vehicle`). |
| `third_party_announcements` | `ThirdPartyAnnouncement` | company, created_by, people, vehicles. |
| `third_party_trainings` | `ThirdPartyTraining` | company, announcement, conducted_by, people. |
| `third_party_visits` | `ThirdPartyVisit` | person, announcement, emergency request, vehicle, entered_by, exited_by. |
| `third_party_emergency_requests` | `ThirdPartyEmergencyRequest` | company, requested_by, decided_by, visit. |
| `module_settings` | `ModuleSetting` | key/value style settings (training validity is edited from Treća lica postavke). Exact column list: see migration `2026_12_10_100005_create_module_settings_table.php`. |

## Business rules that are data rules

These are enforced in PHP, not as database check constraints (unless a migration adds one; none were found as `CHECK`):

- One risk assessment year should be unique (controller validation). Race on two simultaneous creates is **UNKNOWN**.
- Risk `rating` must be recomputed. Do not add a client-writable rating column path.
- Overtime usage must not exceed approved remaining minutes (`OvertimeService`).
- Approval rows point at `production_orders.id`.

Deleting a user, employee, or order can fail or cascade depending on each migration. Do not change `onDelete` without an approved migration and a check of production data.
