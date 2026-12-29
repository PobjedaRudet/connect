# Changelog

This file records documentation and, later, changes made with an explicit request. It is not a reconstruction of every git commit. Older application history is `git log`. Commit subjects on `main` include HR, passes, gate, overtime approval, and travel-order work. They are not copied here, because copying them without reading each diff would invent detail.

## 2026-12-29

Repairs after merging `cursor/pregled-odobravaoca-izlaznica` into `main`.

- Rebuilt `public/build`. The merged `manifest.json` listed 18 pages (overtime approval, Rizici, Treća lica) as dynamic imports without their entries, so every page failed with `Undefined array key "resources/js/Pages/HR/PrekovremeniOdobravanje.vue"`.
- Restored the overtime approval routes (`hr.prekovremeni.odobravanje`, `.odobri`, `.odbij`) and their links in the HR menu and HR sector page.
- Restored access for a nadležna osoba to sick leave and annual leave decisions of inactive employees. Active employees keep the scope from the merged branch.
- Adjusted the overtime, weekend, and sick-leave tests to the merged schema and weekend rules. Added a test for decisions of inactive employees.
- No migration was added or changed.

## 2026-12-14

- Added `docs/PROJECT.md`, `docs/ARCHITECTURE.md`, `docs/DATABASE.md`, `docs/BUSINESS-RULES.md`, `docs/API.md`, `docs/DEPLOYMENT.md`, `docs/SECURITY.md`, `docs/CURRENT-STATUS.md`, `docs/MODULES.md`, and `docs/DEVELOPMENT.md`.
- No application code, configuration, or database structure was changed.
