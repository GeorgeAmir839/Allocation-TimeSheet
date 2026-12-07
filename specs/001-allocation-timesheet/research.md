# Research: Allocation Timesheet

All Technical Context items were resolvable from the repository and package registries; no open
NEEDS CLARIFICATION items remain.

## R1. Spreadsheet library version

- **Decision**: `maatwebsite/excel` (latest is 4.0.x; it requires `illuminate/support ^12.0 || ^13.0` and
  `phpoffice/phpspreadsheet ^5.11`). Install with `composer require maatwebsite/excel` and let Composer pick the
  newest compatible release.
- **Rationale**: Mandated by the constitution (Principle IV); 4.x officially supports Laravel 13. Required PHP
  extensions (`zip`, `xml`, `xmlreader`, `gd`, `mbstring`) are present on the dev machine (PHP 8.4.15).
- **Alternatives considered**: 3.1.x (older Laravel support range); raw PhpSpreadsheet (violates constitution).
- **Follow-up at implementation**: confirm the concern names used below (`ToArray`, `WithMultipleSheets`,
  `SkipsUnknownSheets`, `FromQuery`, `WithHeadings`, `WithMapping`) against the installed major version's docs.

## R2. Picking the "TimeSheet" sheet (fallback to the first sheet)

- **Decision**: Find the index of the sheet named "TimeSheet" (case-insensitive) with PhpSpreadsheet's
  `listWorksheetNames()`, defaulting to `0`, then import only that index through a `WithMultipleSheets` class mapping
  `index => new TimesheetSheetImport()` (a `ToArray` sheet reader). CSV files always use index `0`.
- **Implementation note**: Laravel-Excel 4 selects sheets by name case-sensitively, so a name-keyed `sheets()` map
  could not match `timesheet`; the index lookup replaced it. Multi-sheet import classes must also implement the
  `Maatwebsite\Excel\Concerns\Import` marker interface in 4.x.
- **Rationale**: Reads only one sheet, so the copied sheets in `Allocation_october_new 1.xlsx` are never imported.
  PhpSpreadsheet's sheet lookup by name is case-insensitive; a test confirms `timesheet` matches.
- **Alternatives considered**: Read every sheet and pick in PHP (loads unused sheets into memory).

## R3. Header and value handling

- **Decision**: Read raw rows (no `WithHeadingRow`). Row 1 is the header; each header is normalised
  (`lowercase`, trim, spaces → `_`) and matched to the required set
  `vsts_id, act_work, resourcename, proj_name, area_name, tsk_name, iterationname, ass_date, wfstatusd`.
  Missing columns → whole file refused. Column order is free.
- **Dates**: numeric cell → `PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject()`; `DateTimeInterface`
  → used as is; text → tried in order `Y-m-d`, `d/m/Y`, `d-m-Y`, `d.m.Y` (day-first, matching the team's locale).
  Anything else → "ASS Date is not a valid date".
- **Text values**: trimmed, internal runs of whitespace collapsed. For `ResourceName`, `Proj_Name`, `Area_name`
  the importer reuses the spelling already stored (case-insensitive match), else the first spelling seen in the
  file — so grouping is case-insensitive on both MySQL and SQLite.
- **Status**: compared case-insensitively, stored as `Approved` / `Rejected`.
- **Hours**: numeric, `> 0` and `<= 24`, stored as `DECIMAL(6,2)` (rounded half-up to 2 dp).

## R4. Import execution and re-upload replacement

- **Decision**: Synchronous import inside one `DB::transaction()`:
  1. parse + validate all rows in memory;
  2. if ≥ 1 valid row: `DELETE timesheet_entries WHERE work_date BETWEEN min AND max` (count = rows replaced);
  3. bulk insert valid rows in chunks of 500; insert rejected rows;
  4. update the upload record to `completed`.
  On exception the transaction rolls back and the upload is marked `failed` (outside the transaction).
  A `Cache::lock('timesheet-import', 120)` prevents two overlapping imports.
- **Rationale**: 5,000 rows parse and insert well within SC-001's 30 s; no queue worker needed (Principle V).
  The transaction gives FR-007's all-or-nothing behaviour.
- **Alternatives considered**: Queued import with progress polling (extra moving parts, not needed at this size);
  `WithUpserts` (no natural unique key: identical rows are legitimate per spec).

## R5. "Updates without reloading the page"

- **Decision**: Server-side filtering. The dashboard Blade page hosts an Alpine.js component that calls
  `GET /dashboard/data` (JSON) on every filter/search/sort/page change (search debounced 300 ms), then re-renders
  cards, tables and Chart.js charts. The query string is kept in the address bar with `history.replaceState`, and
  read on page load.
- **Rationale**: Alpine ships with Breeze; no SPA framework (Principle II). Server-side pagination keeps the
  browser light at 50,000 rows.
- **Alternatives considered**: Livewire (forbidden by constitution without amendment); client-side DataTables over
  the full dataset (too much data for SC-005).

## R6. Filters and aggregation

- **Decision**: One Eloquent local scope `TimesheetEntry::scopeFilter(Builder, array $filters)` applies every filter
  (OR within a filter via `whereIn`, AND between filters, search via grouped `LIKE`). Cards, summary, charts, rows,
  total and export all start from the same scoped query, so they can never disagree.
  Indexes on `work_date`, `resource_name`, `area_name`, `project_name`, `vsts_id`, `status`.
- **Rationale**: Single source of truth for FR-014; plain Eloquent (Principle I, V).
- **Alternatives considered**: Separate query-builder class / repository (extra layer).

## R7. Charts

- **Decision**: `chart.js` 4.x from npm (current 4.6.1), imported in `resources/js/dashboard.js`; two horizontal
  bar charts (hours per area, hours per resource), updated in place with `chart.update()`.
- **Rationale**: Constitution Principle II; horizontal bars suit long area/resource names.

## R8. Excel export

- **Decision**: `TimesheetEntriesExport implements FromQuery, WithHeadings, WithMapping, WithEvents` built from the
  same scoped query and sort; an `AfterSheet` event appends the total-hours row and a "Filters" block.
  Download name `timesheet-YYYYMMDD-HHMM.xlsx`.
- **Rationale**: `FromQuery` streams in chunks, fine for 50,000 rows.

## R9. Test data

- **Decision**: Copy `storage/app/samples/Allocation_october_new.xlsx` to `tests/Fixtures/` for the reference-figure
  tests (SC-004). Build small invalid-row and edge-case files in tests as CSV strings written to a temp
  `UploadedFile`, plus one tiny `.xlsx` generated in the test for the sheet-selection case.
- **Rationale**: Principle III — every calculation verified against hand-checked numbers
  (550.25 h / 12 resources / 103 tasks; 554.75 h incl. Rejected).

## R10. Tooling prerequisite

- **Decision**: Per the repository `CLAUDE.md`, run `composer require laravel/boost --dev` and
  `php artisan boost:install` before application code changes.
