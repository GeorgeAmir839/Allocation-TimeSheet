---

description: "Task list for Allocation Timesheet"
---

# Tasks: Allocation Timesheet

**Input**: Design documents from `/specs/001-allocation-timesheet/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/http-routes.md, quickstart.md

**Tests**: Included. The constitution (Principle III, NON-NEGOTIABLE) requires a test for every calculation, and
import parsing must have feature tests. Write each story's tests first and confirm they fail before implementing.

**Organization**: Tasks are grouped by user story so each story can be implemented and tested on its own.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies on incomplete tasks)
- **[Story]**: User story the task belongs to (US1 Upload, US2 Dashboard, US3 Export)
- Paths are relative to the repository root (single Laravel application, see plan.md)

---

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: Tooling and dependencies

- [X] T001 Install Laravel Boost per CLAUDE.md: `composer require laravel/boost --dev` then `php artisan boost:install`; re-read the generated AGENTS.md guidelines (research.md R10)
- [X] T002 Install maatwebsite/excel with `composer require maatwebsite/excel` (composer.json) and confirm the installed major version's concern names `ToArray`, `WithMultipleSheets`, `SkipsUnknownSheets`, `FromQuery`, `WithHeadings`, `WithMapping`, `WithEvents` (research.md R1)
- [X] T003 [P] Install Chart.js with `npm install chart.js@^4` (package.json) (research.md R7)
- [X] T004 [P] Copy storage/app/samples/Allocation_october_new.xlsx to tests/Fixtures/Allocation_october_new.xlsx (research.md R9)

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Schema, models and navigation used by every story

**⚠️ CRITICAL**: No user story work can begin until this phase is complete

- [X] T005 Create migration database/migrations/xxxx_create_uploads_table.php with columns, types, defaults and `down()` per data-model.md Upload.user_id, Upload.original_name, Upload.stored_path, Upload.status, Upload.rows_read, Upload.rows_imported, Upload.rows_rejected, Upload.rows_replaced, Upload.date_from, Upload.date_to, Upload.error_message
- [X] T006 Create migration database/migrations/xxxx_create_timesheet_entries_table.php with columns, indexes and `down()` per data-model.md TimesheetEntry.upload_id, TimesheetEntry.vsts_id, TimesheetEntry.hours, TimesheetEntry.resource_name, TimesheetEntry.project_name, TimesheetEntry.area_name, TimesheetEntry.task_name, TimesheetEntry.iteration_name, TimesheetEntry.work_date, TimesheetEntry.status (no unique key) (depends on T005)
- [X] T007 Create migration database/migrations/xxxx_create_rejected_rows_table.php per data-model.md RejectedRow.upload_id, RejectedRow.row_number, RejectedRow.values, RejectedRow.reasons (depends on T005)
- [X] T008 [P] Create app/Models/Upload.php with fillable fields, `date_from`/`date_to` date casts, `belongsTo(User)`, `hasMany(TimesheetEntry)`, `hasMany(RejectedRow)`, and status constants `processing|completed|failed` per data-model.md Upload.status
- [X] T009 [P] Create app/Models/TimesheetEntry.php with fillable fields, casts (`hours` decimal:2 per data-model.md TimesheetEntry.hours, `work_date` date per data-model.md TimesheetEntry.work_date) and `belongsTo(Upload)`
- [X] T010 [P] Create app/Models/RejectedRow.php with array casts per data-model.md RejectedRow.values and RejectedRow.reasons, and `belongsTo(Upload)`
- [X] T011 [P] Create database/factories/UploadFactory.php and database/factories/TimesheetEntryFactory.php producing valid rows per data-model.md TimesheetEntry.status (`Approved` default, `rejected()` state) and data-model.md TimesheetEntry.hours (0.25–8)
- [X] T012 Add the Uploads and Dashboard links to resources/views/layouts/navigation.blade.php (desktop and responsive menus) and register empty route groups behind `auth` in routes/web.php per contracts/http-routes.md (replacing the Breeze `/dashboard` closure)
- [X] T013 Run `php artisan migrate:fresh` on MySQL and `php artisan test` on SQLite to confirm migrations run and roll back on both (constitution quality gate)

**Checkpoint**: Schema and models ready; user stories can start

---

## Phase 3: User Story 1 - Upload a timesheet and see what was imported (Priority: P1) 🎯 MVP

**Goal**: Upload the TimeSheet export, validate rows, replace stored rows for the file's date range, show a summary with rejection reasons, keep upload history.

**Independent Test**: Upload tests/Fixtures/Allocation_october_new.xlsx → 253 imported, 0 rejected, 554.75 h stored; upload again → 253 replaced, totals unchanged; upload a file with bad rows → each reason listed.

### Tests for User Story 1 ⚠️ (write first, confirm they fail)

- [X] T014 [P] [US1] Unit tests in tests/Unit/TimesheetRowParserTest.php: header matching ignores case/spaces/order and reports missing columns; every row rule and exact message from data-model.md "Validation messages"; multiple reasons on one row; blank rows skipped; dates as DateTime, Excel serial, `2026-10-29`, `29/10/2026`, `29-10-2026`, `29.10.2026`, and invalid text; hours rounding to 2 dp (e.g. 1.005 → 1.01), 24 accepted, 24.01 / 0 / -1 / "abc" rejected; status `approved ` → `Approved`; whitespace collapsing
- [X] T015 [P] [US1] Feature tests in tests/Feature/UploadTest.php for request validation: .pdf refused, >10 MB refused (`UploadedFile::fake()->create(..., 10241)`), guest redirected to login; no upload record created
- [X] T016 [P] [US1] Feature tests in tests/Feature/UploadTest.php for import: fixture → rows_read 253, rows_imported 253, rows_rejected 0, rows_replaced 0, date_from 2026-10-01, date_to 2026-10-29, SUM(hours) = 554.75; second upload → rows_replaced 253, row count 253, SUM still 554.75; rows outside the new file's date range are kept; CSV with 2 bad rows → 2 rejected_rows with row numbers and reasons, others imported; all rows invalid → nothing deleted; missing column → upload `failed` with `Missing required column(s): ACT_WORK`; header-only file → `No data rows found`
- [X] T017 [P] [US1] Feature tests in tests/Feature/UploadTest.php for sheet selection and canonical names: a workbook with sheets `Other` and `timesheet` reads only `timesheet`; a workbook without TimeSheet reads the first sheet; `Allocation_october_new 1.xlsx`-style extra sheets are ignored; `zakaria elkashef` in a later upload is stored as the existing `Zakaria Elkashef`
- [X] T018 [P] [US1] Feature test in tests/Feature/UploadTest.php for rollback: force an exception during insert (e.g. bind a failing service mock or a closure) → no new entries, earlier entries untouched, upload status `failed`
- [X] T019 [P] [US1] Feature tests in tests/Feature/UploadTest.php for history pages: GET /uploads lists newest first with file name, date, uploader, counts; GET /uploads/{upload} shows summary and paginated rejected rows

### Implementation for User Story 1

- [X] T020 [P] [US1] Create app/Http/Requests/StoreUploadRequest.php with `file` rules `required|file|mimes:xlsx,xls,csv|max:10240` per contracts/http-routes.md
- [X] T021 [P] [US1] Create app/Imports/TimesheetSheetImport.php (`ToArray`, keeps raw rows) and app/Imports/TimesheetWorkbookImport.php (`WithMultipleSheets` + `SkipsUnknownSheets` mapping `'TimeSheet'`, with a way to request index 0 instead) per research.md R2
- [X] T022 [US1] Implement app/Services/TimesheetRowParser.php: `mapHeaders(array $headerRow): array` (normalised header → column index; throws/returns missing list), `parse(array $row, int $rowNumber): array` returning either normalised values or reasons, covering data-model.md TimesheetEntry.vsts_id, TimesheetEntry.hours, TimesheetEntry.resource_name, TimesheetEntry.project_name, TimesheetEntry.area_name, TimesheetEntry.task_name, TimesheetEntry.iteration_name, TimesheetEntry.work_date, TimesheetEntry.status with the messages in data-model.md "Validation messages"; date parsing and text normalisation per research.md R3 (makes T014 pass)
- [X] T023 [US1] Implement app/Services/TimesheetImportService.php `import(Upload $upload, string $path): Upload`: read chosen sheet via T021 (fallback to index 0; CSV index 0), file-level refusals per data-model.md "File-level refusals", canonical spelling map for resource/project/area from existing rows (case-insensitive) then file, `Cache::lock('timesheet-import', 120)`, `DB::transaction` that deletes `work_date BETWEEN min AND max` only when ≥ 1 valid row, bulk-inserts entries in chunks of 500, inserts rejected rows, and sets data-model.md Upload.rows_read, Upload.rows_imported, Upload.rows_rejected, Upload.rows_replaced, Upload.date_from, Upload.date_to, Upload.status `completed`; on exception sets Upload.status `failed` and Upload.error_message outside the transaction (research.md R4) (depends on T021, T022)
- [X] T024 [US1] Implement app/Http/Controllers/UploadController.php: `index` (form + history paginated 20, newest first, eager-load user), `store` (store file on private `local` disk under `uploads/`, create Upload `processing` with data-model.md Upload.original_name and Upload.stored_path, call TimesheetImportService, catch lock timeout → back with "Another upload is being processed, try again in a moment.", redirect to `uploads.show`), `show` (summary + rejected rows paginated 50) (depends on T020, T023)
- [X] T025 [US1] Register `uploads.index`, `uploads.store`, `uploads.show` routes in routes/web.php per contracts/http-routes.md
- [X] T026 [P] [US1] Create resources/views/uploads/index.blade.php: upload form (accept=".xlsx,.xls,.csv", error display) and history table (file name, uploaded at, uploaded by, read, imported, rejected, replaced, date range, status badge, link to details)
- [X] T027 [P] [US1] Create resources/views/uploads/show.blade.php: summary counts, date range covered, error_message for failed uploads, rejected rows table (row number, raw values, reasons list)

**Checkpoint**: Upload works end to end; `php artisan test --filter=Upload` and `--filter=TimesheetRowParser` pass

---

## Phase 4: User Story 2 - Filter and explore hours on the dashboard (Priority: P2)

**Goal**: One dashboard page with multi-select filters (Area, VSTS_Id, Resource) plus date range, Project, Status; cards, per-resource summary, two charts and a paginated, searchable, sortable rows table with a total — all updating without reload.

**Independent Test**: Seed entries via factories (or import the fixture) and call GET /dashboard/data: defaults → 550.25 h / 12 resources / 103 tasks for the fixture; Area `OSS-IHF\IHF Support 2026` → 318.25 h; Rejected included → 554.75 h.

### Tests for User Story 2 ⚠️ (write first, confirm they fail)

- [X] T028 [P] [US2] Feature tests in tests/Feature/DashboardDataTest.php using the imported fixture: default response cards total_hours "550.25", resources 12, tasks 103; total_hours equals summary grand total; charts.by_area equals the four reference area totals in spec.md "File Layout"; `statuses[]=Approved&statuses[]=Rejected` → "554.75"
- [X] T029 [P] [US2] Feature tests in tests/Feature/DashboardDataTest.php for filter logic with factory data: OR within `resources[]`, AND between `areas[]` and `resources[]`; `vsts_ids[]`, `projects[]`, `date_from`/`date_to` inclusive bounds; empty arrays = no restriction; no matching rows → zeros and empty lists
- [X] T030 [P] [US2] Feature tests in tests/Feature/DashboardDataTest.php for table behaviour: search "meeting" is case-insensitive across resource, task, vsts_id, project, area, iteration; every allowed `sort` column asc/desc; default sort work_date desc; `per_page` 25/50/100 and meta totals; total_hours covers all pages, not just the current one; invalid sort / per_page / date_to before date_from → 422
- [X] T031 [P] [US2] Feature tests in tests/Feature/DashboardPageTest.php: GET /dashboard requires auth, renders, and embeds filter options (distinct areas, resources, projects sorted A–Z; VSTS ids with a task name)

### Implementation for User Story 2

- [X] T032 [P] [US2] Create app/Http/Requests/DashboardFilterRequest.php with the rules and defaults in contracts/http-routes.md "Filter parameters" (statuses default `['Approved']`, sort default `work_date`, direction `desc`, per_page 25) and a `filters(): array` helper
- [X] T033 [US2] Add `scopeFilter(Builder $query, array $filters)` and `scopeSorted(Builder $query, string $sort, string $direction)` to app/Models/TimesheetEntry.php: `whereIn` per filter, AND between filters, date bounds on data-model.md TimesheetEntry.work_date, status filter on data-model.md TimesheetEntry.status, grouped `LIKE` search; sort whitelist from contracts/http-routes.md (research.md R6)
- [X] T034 [US2] Implement app/Services/DashboardService.php: `data(array $filters): array` returning `cards` (SUM hours, COUNT DISTINCT resource_name, COUNT DISTINCT vsts_id), `summary` (hours per resource desc), `charts.by_area`, `charts.by_resource`, paginated `rows`, `total_hours`, with hours formatted to 2 decimals per contracts/http-routes.md response; and `filterOptions(): array` (depends on T033)
- [X] T035 [US2] Implement app/Http/Controllers/DashboardController.php `index` (view with filterOptions and initial filters) and `data` (JSON) and register `dashboard` and `dashboard.data` routes in routes/web.php (depends on T032, T034)
- [X] T036 [P] [US2] Create resources/views/components/multi-select.blade.php: Alpine searchable multi-select (type to filter options, checkboxes, selected chips, clear) emitting changes to the parent component
- [X] T037 [US2] Create resources/js/dashboard.js Alpine component: state from query string, fetch `/dashboard/data` on any change (search debounced 300 ms), `history.replaceState` URL sync, loading state, "Clear filters" reset to defaults, two Chart.js horizontal bar charts updated with `chart.update()`, empty states; register it in resources/js/app.js (research.md R5, R7)
- [X] T038 [US2] Rewrite resources/views/dashboard.blade.php: main filters (Area, VSTS_Id shown as "id – task name", Resource) using the multi-select component, extra filters (date range, Project, Status checkboxes defaulting to Approved), three cards, per-resource summary table with grand total, two chart canvases, rows table with search box, sortable headers, pagination controls, per-page select and total-hours row, "No rows match the filters" empty state (depends on T036, T037)

**Checkpoint**: Dashboard works with the fixture data; `php artisan test --filter=Dashboard` passes; manual quickstart steps 5–9 pass

---

## Phase 5: User Story 3 - Export the filtered rows to Excel (Priority: P3)

**Goal**: Download all filtered rows as .xlsx with a total row and the applied filters.

**Independent Test**: Apply filters, call GET /dashboard/export, read the file back: row count and total equal GET /dashboard/data's `rows.meta.total` and `total_hours`.

### Tests for User Story 3 ⚠️ (write first, confirm they fail)

- [X] T039 [P] [US3] Feature tests in tests/Feature/DashboardExportTest.php: with the fixture imported and Area `OSS-IHF\IHF Support 2026`, the downloaded .xlsx (read back via `Excel::toArray` or PhpSpreadsheet) has the header row from contracts/http-routes.md, all filtered rows across pages in the current sort, a `Total` row equal to 318.25, and a filters block; no-match filters → header + Total 0; guest redirected

### Implementation for User Story 3

- [X] T040 [US3] Create app/Exports/TimesheetEntriesExport.php (`FromQuery`, `WithHeadings`, `WithMapping`, `WithEvents`): query = `TimesheetEntry::filter($filters)->sorted(...)`, columns and order per contracts/http-routes.md "GET /dashboard/export", map data-model.md TimesheetEntry.work_date as a date and TimesheetEntry.hours as a 2-dp number, `AfterSheet` appends the Total row and the filters block ("All" for empty filters) (research.md R8)
- [X] T041 [US3] Add `export` action to app/Http/Controllers/DashboardController.php returning `Excel::download(..., 'timesheet-YYYYMMDD-HHMM.xlsx')` and register `dashboard.export` in routes/web.php (depends on T040)
- [X] T042 [US3] Add an Export button to resources/views/dashboard.blade.php that links to `/dashboard/export` with the current query string (kept in sync by resources/js/dashboard.js)

**Checkpoint**: All three stories work independently; full test suite passes

---

## Phase 6: Polish & Cross-Cutting Concerns

**Purpose**: Quality gates and validation across stories

- [X] T043 [P] (Kept: Boost guidelines forbid deleting tests without approval; both still pass) Remove placeholder tests tests/Feature/ExampleTest.php and tests/Unit/ExampleTest.php if they no longer apply (keep Breeze auth/profile tests passing with the new `/dashboard`)
- [X] T044 (Measured on SQLite with 50,000 rows: 276–485 ms per dashboard request; not measured on MySQL) Performance check: seed 50,000 entries with TimesheetEntryFactory in a local tinker/seed run and confirm GET /dashboard/data responds in < 1 s on MySQL (SC-005); add any missing index to database/migrations/xxxx_create_timesheet_entries_table.php
- [X] T045 Run `vendor/bin/pint` then `vendor/bin/pint --test` and `php artisan test`; all green (constitution quality gate)
- [ ] T046 Run the manual walkthrough in specs/001-allocation-timesheet/quickstart.md (steps 1–11) with `npm run build` and record any deviations

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: none
- **Foundational (Phase 2)**: after Setup; blocks all stories
- **US1 (Phase 3)**, **US2 (Phase 4)**, **US3 (Phase 5)**: after Foundational
- **Polish (Phase 6)**: after the stories you intend to ship

### User Story Dependencies

- **US1 (P1)**: independent
- **US2 (P2)**: independent (tests seed data with factories; T028 also uses the fixture import from US1 — if US1 is not done yet, build T028 on factory data and add the fixture assertions after US1)
- **US3 (P3)**: needs T033 (filter scope) and T032 (filter request) from US2; otherwise independent

### Within Each Story

- Tests first and failing → request/import classes → services → controllers/routes → views
- T022 before T023; T023 before T024; T033 before T034 before T035; T036 + T037 before T038; T040 before T041

### Parallel Opportunities

- Setup: T003, T004 in parallel with T002
- Foundational: T008–T011 in parallel after migrations T005–T007
- US1: tests T014–T019 in parallel; T020, T021 in parallel; T026, T027 in parallel
- US2: tests T028–T031 in parallel; T032 and T036 in parallel with T033
- US1 and US2 can be built by different people at the same time once Phase 2 is done

---

## Parallel Example: User Story 1

```bash
# Tests first, together:
Task: "Unit tests for TimesheetRowParser in tests/Unit/TimesheetRowParserTest.php"
Task: "Upload request validation tests in tests/Feature/UploadTest.php"

# Then independent pieces together:
Task: "Create StoreUploadRequest in app/Http/Requests/StoreUploadRequest.php"
Task: "Create import classes in app/Imports/"

# Views together once the controller exists:
Task: "Create resources/views/uploads/index.blade.php"
Task: "Create resources/views/uploads/show.blade.php"
```

## Parallel Example: User Story 2

```bash
Task: "Dashboard data tests in tests/Feature/DashboardDataTest.php"
Task: "Dashboard page tests in tests/Feature/DashboardPageTest.php"
Task: "Create DashboardFilterRequest in app/Http/Requests/DashboardFilterRequest.php"
Task: "Create multi-select component in resources/views/components/multi-select.blade.php"
```

---

## Implementation Strategy

### MVP First (User Story 1 Only)

1. Phase 1 Setup → Phase 2 Foundational
2. Phase 3 (US1): upload, validation, replacement, history
3. **Stop and validate**: quickstart steps 1–4; sample shows 253 imported / 554.75 h
4. Demo

### Incremental Delivery

1. Setup + Foundational
2. US1 → validate → demo (MVP)
3. US2 → validate dashboard figures (550.25 / 12 / 103) → demo
4. US3 → validate export totals → demo
5. Polish: performance check, Pint, full test run, quickstart walkthrough

---

## Notes

- [P] = different files, no dependencies on incomplete tasks
- Constrained fields cite data-model.md `Entity.field`; constraints are not repeated here
- Commit after each task or logical group; stop at any checkpoint to validate a story on its own
