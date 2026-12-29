# Modules

Snapshot date: 2026-12-14. Each module lists what exists in source. Cross-links: [BUSINESS-RULES.md](BUSINESS-RULES.md), [API.md](API.md), [DATABASE.md](DATABASE.md).

Shared dependency: `users`, `funkcije`, `adminOrFunkcije`, Jetstream session.

## 1. Home and admin

**Purpose.** Entry screen and admin-only tools.

**Functionality.** `/` renders `Dashboard.vue` with sector cards. `/admin` is admin-only and links to the šihterica audit.

**Files.** `resources/js/Pages/Dashboard.vue`, `resources/js/Pages/Admin/Dashboard.vue`, `resources/js/Layouts/AppLayout.vue`, `app/Http/Controllers/Admin/SihtericaAuditController.php`.

**Tables.** `users`, `sihterica_audit_logs`.

**Routes.** `GET /`, `GET /dashboard` (redirects to `/`), `GET /private`, `GET /admin`, `GET /admin/sihterica-audit`.

**Depends on.** Every other module only as links. The card does not grant access; the target route does.

## 2. Prodaja, nalozi, odobrenja

**Purpose.** Create production orders, approve them, maintain customers and products, show sales charts.

**Functionality.** Order form, created-order list, status, per-role approval screens, duplicate, void, Word export, partner CRUD, product CRUD, reports.

**Controllers.** `ProductionOrderController`, `ApprovalController`, `PartnerController`, `ProductsController`, `ProductController`, `ReportsController`, `Api\OrdersApiController`, `Api\AuthController`.

**Models.** `ProductionOrder`, `ProductionOrderDetail`, `Approval`, `Partner`, `Product`, `Funkcija`.

**Services.** None dedicated. Rules are in `ApprovalController`.

**Tables.** `production_orders`, `production_order_details`, `approvals`, `partners`, `products`, `funkcije`.

**Web.** `/prodaja/dashboard`, `/kupci`, `/proizvodi`, `/izvjestaji/*`, `/nalozi/*`, `/odobrenja/*`, `/productionorders/*`, `/approvals/*`. Middleware details and the Prodaja/Radnik mismatch: [BUSINESS-RULES.md](BUSINESS-RULES.md).

**API.** `/api/v1/orders`, `/api/v1/approvals`, `/api/productionorders/{order}`, product list URLs in [API.md](API.md).

**Mail.** `OrderApprovalMail`, `OrderFinalApprovedMail`, `OrderProxyApprovedInfoMail`, `OrderProductionApprovedInfoMail`, `OrderStatusUpdated`.

**Depends on.** Users and funkcije. Planning can link an order later. Products and partners are required fields on an order (see controller validation before changing).

## 3. Planiranje proizvodnje

**Purpose.** Plan production in time and attach orders.

**Controllers.** `ProductionPlanningController`, `HolidayController`.

**Models.** `ProductionPlan`, `ProductionPlanItem`, `Holiday`, `ProductionOrder`.

**Tables.** `production_plans`, `production_plan_items`, `holidays`.

**Routes.** `/planiranje/proizvodnja`, `/planiranje/gantt`, `/planiranje/vezivanje-naloga`, `/planiranje/praznici`. Middleware: `Proizvodnja`, `Direktor Proizvodnje`, or admin.

**Pages.** `resources/js/Pages/Planiranje/`.

**Depends on.** Production orders when linking. Holidays may also affect šihterica; confirm in `SihtericaController` before assuming the planning holiday table is the šihterica holiday source.

## 4. HR

**Purpose.** People, time, leave, passes, overtime.

**Controllers.** `HR\SihtericaController`, `EmployeePagesController`, `EmployeeController`, `PassController`, `PassSummaryPagesController`, `AutoPassApprovalPagesController`, `AnnualLeaveDecisionPagesController`, `AnnualLeaveUsagePagesController`, `AnnualLeaveApiController`, `SickLeavePagesController`, `OvertimePagesController`, `OvertimeApprovalPagesController`, `OvertimeUsagePagesController`, `DepartmentShiftPagesController`, `BulkDayStatusPagesController`, `LateArrivalApprovalController`, `AttendanceController`, `LeaveController`.

**Services.** `AttendanceService`, `OvertimeService`, `AnnualLeaveService`, `SihtericaAuditLogger`. Concern: `ScopesEmployeesByUser` (a user sees employees they are responsible for, unless admin / Šef HR). Read that trait before widening a list.

**Models.** `Employee`, `Department`, `Shift`, `RadnoMjesto`, `AttendanceRecord`, `Attendance`, `AttendanceDayStatus`, `AttendanceOvertime`, `OvertimeUsage`, `OvertimeUsageAllocation`, `Pass`, `AnnualLeaveDecision`, `AnnualLeaveUsage`, `EmployeeServicePeriod`, `SickLeave`, `Leave`, `SihtericaAuditLog`.

**Tables.** See [DATABASE.md](DATABASE.md) HR section.

**Routes.** `/sector/hr`, `/hr/*`, `/passes`, `/employees`, `/attendances`, `/leaves`, and the inner groups in `routes/web.php` section 6. Outer group funkcije include HR, Šef HR, IT, Radnik, Šef PPZ, Šef finansija, Šef službe za SZOI, Direktor Komercijale, Šef Komercijale. Inner HR pages drop `Radnik` and add a longer list. Šef HR-only: mass status and shift assignment. Employee create/update form: HR and Šef HR.

**Jobs.** Pass created, late arrival, early departure mails.

**Depends on.** Gate comparison for the HR comparison page. Exams are PPZ data on the same employee.

## 5. PPZ / ZNR (medical exams)

**Purpose.** Record medical exams and remind the service.

**Controllers.** `PreglediController`, `KontrolniPreglediController`, `PreglediPoRedosljeduController`, `UpcomingExamsController`.

**Models.** `Pregledi`, `KontrolniPregledi`, `RadniciPoRedosljedu`, `Employee`.

**Tables.** `pregledi`, `kontrolni_pregledi`, `radnici_po_redosljedu`.

**Routes.** `/ppz/dashboard`, `/pregledi/*`, `/ppz/izvjestaj-pregledi`, `/send-pregledi-email`. Middleware: `Šef PPZ`, `PPZ`, or admin. JSON routes in `api.php` are listed in [API.md](API.md) and are a security exception.

**Commands.** `SendUpcomingExamsMail`, `SendExamsNextMonthMail`.

**Depends on.** Employees (`empID`).

## 6. Kapija

**Purpose.** Record gate passage and compare it with building attendance.

**Controllers.** `KapijaController`, `Api\GateScanController`.

**Services.** `GateService`, `GateComparisonService`.

**Model / table.** `GateLog` / `gate_logs`.

**Routes.** `GET /kapija`, `GET /kapija/poredjenje` (HR, Šef HR, Kapija, Šef PPZ, or admin). `GET /kapija/data` is only `auth`. HR corrections: `/hr/poredjenje-kapije`. Terminal: `POST /api/gate-scan`.

**Depends on.** Employees (RFID) and attendance records for comparison. Gate scans must not change work-hour totals (comment on the route and in `GateScanController`).

## 7. Procjena rizika

**Purpose.** Yearly risk and opportunity assessment per department, with a locked approved form.

**Controllers.** `Rizici\RiskAssessmentPagesController`, `RiskItemPagesController`, `RiskReportPagesController`, `RiskSettingsPagesController`, `RiskAccessSettingsController`, `RiskDepartmentEntryController`. Concern: `HandlesRiskItems`.

**Services.** `RiskRating`, `RiskAccess`.

**Models.** `RiskAssessment`, `RiskItem`, `RiskProcess`, `RiskDepartmentAccess`, `Department`.

**Tables.** `risk_assessments`, `risk_items`, `risk_processes`, `risk_department_access`.

**Routes.**

- `/rizici/postavke` — Šef službe za SZOI or admin (processes and access grants)
- `/rizici/odjel-unos` — authenticated users who pass `riskDepartment`
- `/rizici` — Šef službe za SZOI or admin (years, full item CRUD, report, approve, revert, docx)

**Pages.** `resources/js/Pages/Rizici/`, `resources/js/Components/RiziciNav.vue`.

**Depends on.** `departments` (every department is listed for a year). Users for prepared/approved names.

**Tests.** `tests/Feature/Risk*Test.php`.

## 8. Treća lica

**Purpose.** External companies and people on site, announcement form 8.4.01.5, training, entry and exit, emergency entry.

**Controllers.** `TrecaLica\ExternalCompanyController`, `AnnouncementController`, `ThirdPartyController`, `GateController`, `VisitLogController`, `EmergencyRequestController`, `SettingsController`.

**Services.** `ThirdPartyStatusService`.

**Models.** `ExternalCompany`, `ThirdParty`, `ThirdPartyVehicle`, `ThirdPartyAnnouncement`, `ThirdPartyTraining`, `ThirdPartyVisit`, `ThirdPartyEmergencyRequest`, `ModuleSetting`.

**Tables.** See [DATABASE.md](DATABASE.md).

**Routes.** Prefix `/treca-lica`. PPZ writes the register and announcements. Kapija plus PPZ write training and entry. HR can read presence and the visit log. Settings: Šef PPZ or admin.

**Jobs / mail.** `SendThirdPartyEmergencyRequestEmailJob`, `ThirdPartyEmergencyRequestMail`, `ThirdPartyExpiryMail`. Command `app:send-third-party-expiry-mail`.

**Tests.** `tests/Feature/TrecaLica*Test.php`, `tests/Unit/ThirdPartyStatusServiceTest.php`.

**Depends on.** Users (who entered, who decided). Not on employee RFID; people are `third_parties`.

## 9. Auth

**Purpose.** Login, password, profile, API tokens.

**Files.** `routes/auth.php`, Fortify/Jetstream actions under `app/Actions` if published (confirm before editing), `app/Models/User.php`, `resources/js` Jetstream pages (profile).

**Routes.** Standard Fortify routes plus `/profile` inside the wide HR middleware group. A user whose funkcija is not in that outer list cannot open `/profile` even if they can log in. That includes `Prodaja` and `Direktor Proizvodnje` unless they are admin. **Confirm before changing profile access.**

**Depends on.** `users` only.
