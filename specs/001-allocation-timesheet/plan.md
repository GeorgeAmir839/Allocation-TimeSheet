# Implementation Plan: Allocation Timesheet

**Branch**: `001-allocation-timesheet` | **Date**: 2026-11-22 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/001-allocation-timesheet/spec.md`

## Summary

Internal Laravel app that imports the team's timesheet export (sheet "TimeSheet", 9 fixed columns), validates each
row, stores valid rows and replaces earlier rows for the dates the file covers, and keeps an upload history. A single
dashboard page (Blade + Alpine + Chart.js) calls one JSON endpoint to show cards, a per-resource summary, two charts
and a paginated rows table, all driven by one shared Eloquent filter scope; the same filters drive an Excel export.

## Technical Context

**Language/Version**: PHP 8.3+ (dev machine 8.4.15), Laravel 13.17

**Primary Dependencies**: Laravel Breeze (Blade), Tailwind CSS 3, Alpine.js 3, Chart.js 4 (new, npm),
maatwebsite/excel 4.x (new, Composer) — see [research.md](research.md) R1, R7

**Storage**: MySQL (app, `.env`), SQLite in-memory (tests); uploaded files on the private `local` disk under `uploads/`

**Testing**: Pest 5 + pest-plugin-laravel (`php artisan test`), Pint

**Target Platform**: Internal web app, desktop browsers

**Project Type**: Web application (Laravel monolith)

**Performance Goals**: 5,000-row upload summarised in < 30 s; dashboard refresh < 1 s at 50,000 rows

**Constraints**: Upload .xlsx/.xls/.csv ≤ 10 MB; synchronous import inside one transaction; no SPA framework

**Scale/Scope**: Tens of thousands of rows/year; ~10–50 users; 3 pages (Uploads, Upload detail, Dashboard)

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Check | Pre-design | Post-design |
|-----------|-------|-----------|-------------|
| I. Laravel conventions | Eloquent models + migrations; `StoreUploadRequest`, `DashboardFilterRequest`; logic in `app/Services`; thin controllers | ✅ | ✅ |
| II. Server-rendered UI | Blade + Breeze + Tailwind; Alpine for interactivity; Chart.js; figures computed server-side, sent as JSON | ✅ | ✅ |
| III. Tested calculations | Unit tests for row parsing/validation; feature tests for totals, counts, replacement, filters and export against sample reference figures | ✅ | ✅ |
| IV. Safe imports | maatwebsite/excel; `mimes:xlsx,xls,csv`, `max:10240`; row validation before save; files on private disk | ✅ | ✅ |
| V. Simplicity | Monolith; no repositories/DTO layers (one model scope for filters); MySQL/SQLite only; 2 new deps justified (Excel I/O required by constitution, charts required by spec) | ✅ | ✅ |
| Quality gates | `php artisan test`, `vendor/bin/pint --test`; reversible migrations | ✅ | ✅ |

No violations → Complexity Tracking not needed.

## Project Structure

### Documentation (this feature)

```text
specs/001-allocation-timesheet/
├── plan.md              # This file
├── research.md          # Phase 0 output
├── data-model.md        # Phase 1 output
├── quickstart.md        # Phase 1 output
├── contracts/
│   └── http-routes.md   # Phase 1 output
└── tasks.md             # Phase 2 output (/speckit-tasks)
```

### Source Code (repository root)

```text
app/
├── Exports/
│   └── TimesheetEntriesExport.php      # FromQuery + headings + total row + filters block
├── Http/
│   ├── Controllers/
│   │   ├── DashboardController.php     # index, data (JSON), export
│   │   └── UploadController.php        # index, store, show
│   └── Requests/
│       ├── DashboardFilterRequest.php  # filter/sort/page params + defaults
│       └── StoreUploadRequest.php      # mimes:xlsx,xls,csv max:10240
├── Imports/
│   ├── TimesheetWorkbookImport.php     # WithMultipleSheets + SkipsUnknownSheets ('TimeSheet')
│   └── TimesheetSheetImport.php        # ToArray: raw rows of the chosen sheet
├── Models/
│   ├── RejectedRow.php
│   ├── TimesheetEntry.php              # scopeFilter(), scopeSorted()
│   └── Upload.php
└── Services/
    ├── TimesheetRowParser.php          # header mapping, row normalisation + validation (pure, unit-tested)
    ├── TimesheetImportService.php      # lock, transaction, replace-by-date-range, bulk insert, counts
    └── DashboardService.php            # cards, summary, charts, paginated rows, total

database/migrations/
├── xxxx_create_uploads_table.php
├── xxxx_create_timesheet_entries_table.php
└── xxxx_create_rejected_rows_table.php

resources/
├── js/
│   ├── app.js                          # registers dashboard component
│   └── dashboard.js                    # Alpine component: fetch, URL sync, Chart.js charts
└── views/
    ├── components/multi-select.blade.php   # searchable multi-select (Alpine)
    ├── dashboard.blade.php                 # replaces Breeze placeholder
    └── uploads/
        ├── index.blade.php                 # form + history
        └── show.blade.php                  # summary + rejected rows

routes/web.php                              # routes per contracts/http-routes.md

tests/
├── Fixtures/Allocation_october_new.xlsx
├── Unit/TimesheetRowParserTest.php
└── Feature/
    ├── UploadTest.php                  # validation, sample import, re-upload, failure rollback, history
    ├── DashboardDataTest.php           # cards, summary, charts, filters, search, sort, pagination
    └── DashboardExportTest.php         # export rows + totals
```

**Structure Decision**: Standard single Laravel application using the existing `app/`, `resources/`, `routes/`,
`tests/` folders. Only conventional Laravel directories are added (`Imports`, `Exports`, `Services`, `Requests`).

## Key Design Decisions

1. **One filter scope for everything** — `TimesheetEntry::filter($filters)` feeds cards, summary, charts, rows,
   total and export, guaranteeing FR-014 consistency (research R6).
2. **Replace by date range in a transaction** — delete `work_date BETWEEN min AND max` then insert, all-or-nothing,
   guarded by a cache lock (research R4).
3. **Only the "TimeSheet" sheet** (fallback: first sheet) is read (research R2).
4. **Canonical spelling on import** so grouping is case-insensitive on any database (research R3).
5. **Alpine + JSON endpoint** for no-reload updates, with the query string kept in the URL (research R5).
6. **Prerequisite**: install Laravel Boost per `CLAUDE.md` before writing application code (research R10).

## Complexity Tracking

No constitution violations.
