# Business rules

Snapshot date: 2026-12-14. Rules below are what the code does. They are not a signed company policy document. If code and a paper form disagree, the code is what the app will do, and the paper rule is **UNKNOWN** until someone confirms a change.

See [MODULES.md](MODULES.md), [SECURITY.md](SECURITY.md), [DATABASE.md](DATABASE.md).

## Users and permissions

- A user has a string `funkcija` and boolean admin flags `isadmin` and `is_admin`. Either admin flag grants admin bypass in `AdminOrFunkcije` and `AdminOnly` (`User::getIsadminAttribute` ORs them for the `isadmin` attribute).
- Route lists name the funkcija exactly, including spaces and diacritics (`Šef Komercijale`, `Šef službe za SZOI`). A typo or a trailing space in the database will deny access. `AdminOrFunkcije` trims both sides.
- `isadmin` bypasses `adminOrFunkcije` even when the funkcija is not in the list.
- `bossOrAdmin` allows any funkcija whose text contains šef/sef/direktor. It is registered but its call sites in `routes/web.php` were not found in the route scan. Confirm before relying on it.
- Risk department entry is a second layer: `risk_department_access` plus `EnsureRiskDepartmentAccess` (`read` or `write`). Admin and Šef službe za SZOI also use the main `/rizici` routes.

## Production order approval

Hierarchy in `ApprovalController::approvalHierarchy`:

1. Radnik
2. Šef Komercijale
3. Direktor Komercijale
4. Direktor Proizvodnje
5. Šef Operative

The order of steps follows `funkcije.Redosljed` among those names.

Production signature group: `Direktor Proizvodnje`, `Zamjenik1`, `Zamjenik2`. The first signature closes the other two pending rows as proxy (`signed_by_proxy`). Mail to that step goes to all three (`notifyProductionGroup`). Zamjenik signatures are described as proxy for the director in notification text.

On send for approval, the Radnik step is auto-approved for the creator when that step exists. The next funkcija after Radnik becomes the pending step. Status text is stored on the order (`na odobrenju kod ...`, `odbijeno`, and approval updates). Exact status strings are set in `ApprovalController`; read that method before changing a label.

Reject sets the order status to `odbijeno`.

Final approval queues `OrderFinalApprovedMail` to participants. Intermediate steps queue `OrderApprovalMail`. Proxy and production-approved info mails exist (`OrderProxyApprovedInfoMail`, `OrderProductionApprovedInfoMail`).

Signed email links:

- `approvals.email.direct` approves from a signed URL (still subject to the controller's own checks).
- `approvals.email.open` opens the pending list if the logged-in user id matches the signed `uid`.

UI mismatch (current source):

- `/prodaja/dashboard` card **Nalozi** (`resources/js/Pages/Nalozi/ProdajaDashboard.vue`) sends every funkcija other than Radnik, Direktor Komercijale, and Direktor Proizvodnje to `/odobrenja/moja`.
- `/odobrenja/moja` allows Šef Komercijale, Direktor Komercijale, Direktor Proizvodnje, Zamjenik1, Zamjenik2, Šef Operative. **Prodaja is not in that list.**
- Create pages `/nalozi/nalozi-za-proizvodnju` and `/nalozi/kreirani` allow **Prodaja** and **Šef Komercijale** only. The comment above those routes still says "Radnik, Šef Komercijale".
- `ProductionAppLayout.vue` still shows "Kreiraj nalog" only when funkcija is `Radnik` or `Šef Komercijale`.

Do not "fix" this without an approved decision about which funkcija may create orders.

## Risk rating

`App\Services\RiskRating` is the only rating authority.

Probability (V) and impact (U) are integers 1–5. The matrix (V row, U column) is:

| V \ U | 1 | 2 | 3 | 4 | 5 |
|---|---|---|---|---|---|
| 5 | SR | VR | VR | VVR | VVR |
| 4 | SR | SR | VR | VR | VVR |
| 3 | NR | SR | SR | VR | VR |
| 2 | NR | NR | SR | SR | VR |
| 1 | NR | NR | NR | SR | SR |

Conclusions:

- VVR: immediate danger, immediate action
- VR: heightened attention
- SR: possible, not an expected danger
- NR: minimal probability and negligible impact

Standards, in form order: ISO 9001, ISO 14001, ISO 45001, ISO 50001.

Client-sent `rating`, `conclusion`, and `created_by` must be ignored. `created_by` is the signed-in user on create and must stay unchanged on update.

Opportunity: if the user says there is an opportunity, the opportunity text is required. If not, the text is not required. Approved assessments reject create, update, and delete (403). Admin revert sets status back to draft and clears approval fields; prepared-by stays.

Word export: `GET /rizici/{id}/obrazac.docx`, file name pattern `Obrazac-6.1.01.2-rizici-{year}.docx`.

## Attendance, passes, overtime

Implemented in services and HR controllers. These are production calculations; change them only with an approved example (employee, date, expected hours).

- Šihterica reads `attendance_records`, day statuses, leave, sick leave, passes, and gate comparison data. Priority between sick leave and a public holiday was changed so sick leave wins (November 2026 work). Re-read `SihtericaController` before changing priority again.
- A late arrival inside the shift must not reduce šihterica hours (commit on `main`: "Kašnjenje unutar smjene više ne smanjuje sate na šihterici"). The exact formula is in `AttendanceService` / `SihtericaController`.
- Weekend days can count as regular work, stimulation, or overtime (`attendance_overtimes`). A weekend that is overtime is not also a regular working day.
- Overtime appears for use only after approval (`attendance_overtimes` approval fields). `OvertimeService` checks remaining minutes and returns a shortage message in Bosnian.
- Passes: a pass can be opened from a scan while the employee is checked in. `app:close-stale-passes` runs every minute and closes passes at end of shift. Late arrival and early departure can create an approval mail with a signed link (`LateArrivalApprovalController`). The approver chooses the pass type from the mail without a normal login, because the URL is signed.
- Manual šihterica create/update/delete is written to `sihterica_audit_logs`.

Travel orders (putni nalog) were added in October 2026 commits. The current model/table name in this tree was not re-verified in this documentation pass. Treat travel-order behavior as **confirm in `SihtericaController` and migrations before editing**.

## Third parties

- Announcements (Obrazac 8.4.01.5) are entered by Šef PPZ / PPZ.
- Gate staff (funkcija Kapija, plus PPZ) record training and entry/exit.
- HR and Šef HR can read who is inside and the visit log. They do not get the exit-write routes (those are on the Kapija/PPZ group).
- Emergency entry: Kapija/PPZ creates a request; PPZ decides; entry is posted after approval. Email decision links are signed for 12 hours (comment in `routes/web.php`). The route group still requires an authenticated PPZ user.
- Training validity length is a module setting, not a hard-coded number in this document. Read `ModuleSetting` usage before changing it.
- `ThirdPartyStatusService` decides whether a person is allowed (training, announcement). Read it before changing entry checks.

## Medical exams

- Upcoming and next-month lists exist as pages and as scheduled mails.
- `app:send-upcoming-exams-mail` is scheduled `monthlyOn(3, '07:54')`. The comment above it says the 1st day at midnight. The code wins: day 3 at 07:54.
- `app:send-exams-next-month-mail` is `monthlyOn(30, '12:57')`. Months without day 30 will not run this event. That is Laravel scheduler behavior.
- `app:send-third-party-expiry-mail` is `monthlyOn(3, '08:00')`.

## What not to invent

No general ledger, payroll calculation, or warehouse stock movement was found. Finansije and the Proizvodnja home card are marked WIP on the dashboard. Do not build them because the card exists.
