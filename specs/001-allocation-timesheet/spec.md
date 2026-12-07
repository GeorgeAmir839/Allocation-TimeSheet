# Feature Specification: Allocation Timesheet

**Feature Branch**: `001-allocation-timesheet`

**Created**: 2026-11-22

**Status**: Draft

**Input**: User description: "Build an 'Allocation Timesheet' app. Upload the team's timesheet export (sample `storage/app/samples/Allocation_october_new.xlsx`), validate each row, import valid rows, show imported/rejected counts with reasons, replace existing rows for the dates covered on re-upload, keep an upload history. One simple dashboard page with multi-select filters, cards, a filtered table with search/sort/pagination and totals, a per-resource summary, charts, and Excel export — all updating without a page reload."

## Clarifications

### Session 2026-11-22

- Q: Which spreadsheet layout should uploads accept? → A: Only the real export layout of `Allocation_october_new.xlsx` (sheet "TimeSheet": VSTS_Id, ACT_WORK, ResourceName, Proj_Name, Area_name, TSK_Name, IterationName, ASS Date, WFStatusd). Billable, Client, the billable vs non-billable report and any project settings screen are removed from scope.
- Q: What happens when a period is uploaded again? → A: The new file replaces all stored rows whose date falls within the dates covered by the new file; no duplicates are created.
- Q: What does the application contain? → A: An upload page, an upload history, and one simple dashboard page (filters, cards, filtered table, per-resource summary, two charts, Excel export). Separate data view, monthly reports, weekly chart and overtime/under-allocation table are removed from scope.

## File Layout

The only accepted layout is the timesheet export, as in `Allocation_october_new.xlsx`:

| Column        | Meaning                                            | Example                                        |
|---------------|----------------------------------------------------|------------------------------------------------|
| `VSTS_Id`     | Work-item (task) number                            | `1131681`                                      |
| `ACT_WORK`    | Hours worked                                       | `6`, `1.5`, `0.25`                             |
| `ResourceName`| Person who logged the time                         | `Zakaria Elkashef`                             |
| `Proj_Name`   | Project                                            | `OSS-IHF`                                      |
| `Area_name`   | Project area                                       | `OSS-IHF\IHF Support 2026`                     |
| `TSK_Name`    | Task title                                         | `Meeting and Misc`                             |
| `IterationName` | Iteration / sprint path                          | `OSS-IHF\IHF Support - 2026`                   |
| `ASS Date`    | Date the hours were worked                         | `2026-10-29`                                   |
| `WFStatusd`   | Approval status: `Approved` or `Rejected`          | `Approved`                                     |

Reference figures for the sample sheet "TimeSheet" (used in acceptance tests): 253 rows, dates 2026-10-01 to
2026-10-29; all rows 554.75 hours; Approved rows 248 / 550.25 hours / 12 resources / 103 distinct VSTS_Id.
Approved hours per area: `OSS-IHF\IHF Support 2026` 318.25, `Credit Agricole Portal Revamp\Website Enhancements`
127.5, `Credit Agricole Portal Revamp\Support 2026` 52.5, `Credit Agricole Portal Revamp\Support 2027` 52.0.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Upload a timesheet and see what was imported (Priority: P1)

A team lead uploads the monthly timesheet export. The system checks every row, stores the valid ones and shows
how many rows were imported and rejected, with the reason for each rejected row. Uploading a file for dates that
were already imported replaces those dates' rows instead of adding duplicates. Every upload is kept in a history.

**Why this priority**: The dashboard has nothing to show until data can be imported.

**Independent Test**: Upload the sample file, check the counts; upload it again and confirm stored totals are
unchanged; upload a file with broken rows and check each reason.

**Acceptance Scenarios**:

1. **Given** a signed-in user, **When** they upload `Allocation_october_new.xlsx`,
   **Then** 253 rows are imported, 0 rejected, and stored hours total 554.75.
2. **Given** the sample was already imported, **When** the same file is uploaded again,
   **Then** the rows dated 2026-10-01 to 2026-10-29 are replaced, stored hours still total 554.75 and the summary
   says how many earlier rows were replaced.
3. **Given** a file where row 12 has `ACT_WORK` = "abc" and row 40 has an empty `ResourceName`,
   **When** it is uploaded, **Then** those 2 rows are rejected with "row 12: ACT_WORK must be a number greater than 0"
   and "row 40: ResourceName is required", and all other valid rows are imported.
4. **Given** a .pdf file, a file over 10 MB, or a workbook missing the `ACT_WORK` column,
   **When** it is uploaded, **Then** it is refused with a clear message and nothing is stored or replaced.
5. **Given** several uploads have been made, **When** the user opens Upload History,
   **Then** each entry shows file name, upload date/time, uploaded by and row count (rows read, imported, rejected,
   replaced), newest first, and the rejected rows of any upload can be viewed.

---

### User Story 2 - Filter and explore hours on the dashboard (Priority: P2)

A manager opens the dashboard and narrows the data with multi-select filters for Area, Task (VSTS_Id) and
Resource — for example, several resources within one area — plus a date range, Project and Status. Cards, a
summary per resource, two charts and the detailed rows table all update together, without reloading the page.

**Why this priority**: This is the reason the data is imported; it depends on Story 1.

**Independent Test**: Import the sample, apply filters alone and in combination, and compare cards, charts,
summary and table with the reference figures above or hand-calculated values.

**Acceptance Scenarios**:

1. **Given** the sample is imported, **When** the dashboard opens with no filters changed,
   **Then** only Approved rows are included and the cards show Total hours 550.25, Resources 12, Tasks 103.
2. **Given** the dashboard, **When** the user selects Area `OSS-IHF\IHF Support 2026`,
   **Then** total hours show 318.25 and the cards, summary, charts and table show only that area's rows.
3. **Given** Area `Credit Agricole Portal Revamp\Website Enhancements` is selected, **When** the user also selects
   two resources in the Resource filter, **Then** only rows matching that area AND either of those two resources
   are shown.
4. **Given** any filters, **When** the user changes Status to include Rejected,
   **Then** Rejected rows are added to every figure (all rows total 554.75 with no other filters).
5. **Given** filtered results, **When** the user searches "meeting", sorts by ACT_WORK descending and moves to
   page 2, **Then** search, sort and filters are all kept, and the total-hours row reflects all filtered rows,
   not only the visible page.
6. **Given** filters are set, **When** the user copies the page address and opens it in a new tab,
   **Then** the same filters are applied.

---

### User Story 3 - Export the filtered rows to Excel (Priority: P3)

After filtering, the user downloads the filtered rows as an Excel file to share.

**Why this priority**: Useful for sharing, but the on-screen dashboard already answers the questions.

**Independent Test**: Apply filters, export, open the file and compare row count and total hours with the screen.

**Acceptance Scenarios**:

1. **Given** filters and a search are applied, **When** the user clicks Export,
   **Then** an .xlsx file downloads containing every filtered row (all pages), in the current sort order, with the
   same columns as the table and a final total-hours row equal to the on-screen total.
2. **Given** filters that match no rows, **When** the user clicks Export,
   **Then** the file contains the header row and a total of 0.

---

### Edge Cases

- Workbook has no sheet named "TimeSheet" → the first sheet is read. Other sheets are ignored.
- Empty sheet or header row only → refused with "No data rows found"; nothing replaced.
- Fully blank rows → ignored and not counted as rejected.
- `ACT_WORK` blank, non-numeric, 0 or negative, or more than 24 → row rejected.
- `ASS Date` blank or not a valid date → row rejected. Dates stored as real dates, as spreadsheet date numbers, or as
  text such as `29/10/2026` or `2026-10-29` are accepted.
- `VSTS_Id` blank or not a whole number → row rejected.
- `WFStatusd` not `Approved` or `Rejected` (compared ignoring case and spaces) → row rejected. `Rejected` rows are
  valid and imported; they are only hidden by the default Status filter.
- If every row in a file is rejected → nothing is imported and nothing is replaced.
- Replacement only affects dates between the earliest and latest valid date in the new file; rows outside that
  range are kept.
- Text values are trimmed; values differing only by case or extra spaces (e.g. `meeting and misc` vs `Meeting and Misc`)
  are grouped as one value in filters, summary and charts.
- An upload that fails partway → nothing from it is stored, earlier rows are not removed, and the history entry is
  marked Failed.
- Filters that match no rows → cards show 0, summary and table show "No rows match the filters", charts show an
  empty state.

## Requirements *(mandatory)*

### Functional Requirements

**Upload & import**

- **FR-001**: Signed-in users MUST be able to upload a timesheet file of type .xlsx, .xls or .csv, at most 10 MB; any other type or size MUST be refused before the file is read.
- **FR-002**: The system MUST read the sheet named "TimeSheet" (ignoring case) or, if none exists, the first sheet; other sheets MUST be ignored.
- **FR-003**: The sheet MUST contain the headers `VSTS_Id, ACT_WORK, ResourceName, Proj_Name, Area_name, TSK_Name, IterationName, ASS Date, WFStatusd` (matched ignoring case and surrounding spaces; column order does not matter). A file missing any of them MUST be refused, naming the missing columns.
- **FR-004**: Each row MUST be validated: `VSTS_Id` a whole number; `ACT_WORK` a number greater than 0 and at most 24; `ResourceName`, `Proj_Name`, `Area_name` and `TSK_Name` present; `ASS Date` a valid date; `WFStatusd` `Approved` or `Rejected`. `IterationName` is optional.
- **FR-005**: Valid rows MUST be stored and invalid rows MUST NOT. Each rejected row MUST be reported with its row number and every reason it failed.
- **FR-006**: When a file has at least one valid row, the system MUST first remove all stored rows dated from the earliest to the latest valid `ASS Date` in that file, then store the file's valid rows, so re-uploading never creates duplicates.
- **FR-007**: An upload MUST be all-or-nothing: if it fails partway, no new rows are kept and no earlier rows are removed.
- **FR-008**: After each upload the system MUST show: rows read, rows imported, rows rejected, earlier rows replaced, the date range covered, and the list of rejected rows with reasons.
- **FR-009**: The system MUST keep an upload history entry for each upload: file name, upload date/time, uploaded by, rows read, rows imported, rows rejected, rows replaced, date range covered and status (Completed / Failed). Users MUST be able to list the history (newest first) and view the rejected rows of any upload.

**Dashboard filters**

- **FR-010**: The dashboard MUST provide main filters for Area (`Area_name`), Task (`VSTS_Id`, shown with its `TSK_Name`) and Resource (`ResourceName`). Each MUST allow selecting several values and be searchable by typing.
- **FR-011**: The dashboard MUST provide extra filters: date range (from/to on `ASS Date`), Project (`Proj_Name`, multi-select) and Status (`WFStatusd`: Approved, Rejected, or both; default Approved only).
- **FR-012**: Within one filter, selected values combine with OR; different filters combine with AND. An empty filter means "no restriction" (except Status, which defaults to Approved).
- **FR-013**: The options offered in each filter MUST come from the stored data.
- **FR-014**: Every figure on the dashboard (cards, summary, charts, table, totals, export) MUST respect all current filters and the search text.
- **FR-015**: Any change to filters, search, sorting or page MUST update the dashboard without a full page reload, and MUST be reflected in the page address so the view can be bookmarked or shared. A "Clear filters" action MUST reset to defaults.

**Dashboard content**

- **FR-016**: Cards MUST show total hours (sum of `ACT_WORK`), number of resources (distinct `ResourceName`) and number of tasks (distinct `VSTS_Id`).
- **FR-017**: A rows table MUST show `ASS Date, ResourceName, VSTS_Id, TSK_Name, Proj_Name, Area_name, IterationName, ACT_WORK, WFStatusd` with free-text search (case-insensitive, across resource, task name, VSTS_Id, project, area and iteration), sorting by any column, and pagination (default 25 rows per page; 25/50/100 selectable). Default sort: `ASS Date` newest first.
- **FR-018**: The rows table MUST show a total-hours row for all filtered rows across all pages.
- **FR-019**: A summary table MUST list total hours per `ResourceName` for the current filters, sorted by hours descending, with a grand total equal to the total-hours card.
- **FR-020**: The dashboard MUST show a chart of total hours per `Area_name` and a chart of total hours per `ResourceName`.
- **FR-021**: Users MUST be able to export the filtered rows to an .xlsx file containing all filtered rows (not just the current page), in the current sort order, with the table's columns, a final total-hours row, and the applied filters listed in the file.

**Access & accuracy**

- **FR-022**: All pages MUST require sign-in; any signed-in user can upload, view history, use the dashboard and export.
- **FR-023**: All totals and counts MUST match hand-calculated values exactly, with hours shown to two decimal places.

### Key Entities

- **Timesheet Entry**: One imported row — VSTS_Id, hours (`ACT_WORK`), resource name, project name, area name, task name, iteration name, date (`ASS Date`), status (`WFStatusd`) and the upload it came from.
- **Upload**: One file upload — original file name, uploaded by (user), uploaded at, rows read, rows imported, rows rejected, rows replaced, earliest and latest date covered, status.
- **Rejected Row**: A row that failed validation — its upload, row number, raw values and the list of reasons.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A user can upload a monthly file of up to 5,000 rows and see the import summary within 30 seconds.
- **SC-002**: 100% of rejected rows show a row number and at least one specific reason; no invalid row is ever stored.
- **SC-003**: Uploading the same file twice leaves stored row count and total hours unchanged.
- **SC-004**: With the sample file imported, the dashboard defaults show 550.25 hours, 12 resources and 103 tasks, and per-area hours match the reference figures exactly.
- **SC-005**: With 50,000 stored rows, the dashboard shows updated results within 1 second of a filter, search, sort or page change.
- **SC-006**: An exported file opened in Excel has the same row count and total hours as the on-screen table in 100% of checks.
- **SC-007**: A team lead can go from upload to a filtered Excel export for one area in under 2 minutes, without opening the source spreadsheet.

## Assumptions

- Users are internal staff signed in through the application's existing login; there are no separate roles.
- Hours are decimal hours (1.5 = 1 h 30 min).
- "Dates covered by the new file" means every date from the earliest to the latest valid date in the file; replacement applies to all resources, projects and areas on those dates.
- Rows that are identical within one file are all imported, since one person may log the same hours on the same task twice in a day.
- Uploaded files are kept for audit for as long as their history entry exists.
- Editing or deleting individual rows in the application is out of scope; corrections are made by uploading a corrected file.
- Out of scope for this version: Billable, Client, Employee ID, overtime and under-allocation tracking, weekly and monthly reports, and a separate data view page.
- Data volume is tens of thousands of rows per year.
