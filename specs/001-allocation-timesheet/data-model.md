# Data Model: Allocation Timesheet

Three new tables plus the existing `users` table. All migrations implement `down()` and run on SQLite and MySQL.

```text
users 1 ──< uploads 1 ──< timesheet_entries
                   1 ──< rejected_rows
```

## uploads → `App\Models\Upload`

| Column          | Type                       | Notes                                              |
|-----------------|----------------------------|----------------------------------------------------|
| id              | bigint PK                  |                                                    |
| user_id         | FK → users, restrict       | "Uploaded by"                                      |
| original_name   | string(255)                | File name as uploaded                              |
| stored_path     | string(255)                | Path on the private `local` disk (`uploads/…`)     |
| status          | string(16)                 | `processing` → `completed` \| `failed`             |
| rows_read       | unsigned int, default 0    | Non-blank data rows                                |
| rows_imported   | unsigned int, default 0    |                                                    |
| rows_rejected   | unsigned int, default 0    |                                                    |
| rows_replaced   | unsigned int, default 0    | Earlier entries deleted by this upload             |
| date_from       | date, nullable             | Earliest valid `ASS Date` in file                  |
| date_to         | date, nullable             | Latest valid `ASS Date` in file                    |
| error_message   | text, nullable             | File-level refusal / failure reason                |
| created_at / updated_at | timestamps         | `created_at` = upload date/time                    |

Relations: `belongsTo(User)`, `hasMany(TimesheetEntry)`, `hasMany(RejectedRow)`.

**State transitions**: `processing` → `completed` (transaction committed) or `processing` → `failed`
(file-level refusal after save, or exception; no entries changed). File type/size refusals (FR-001) happen in the
Form Request and create no upload record.

## timesheet_entries → `App\Models\TimesheetEntry`

| Column          | Type                        | Source column   | Rule                                   |
|-----------------|-----------------------------|-----------------|----------------------------------------|
| id              | bigint PK                   |                 |                                        |
| upload_id       | FK → uploads, nullOnDelete  |                 |                                        |
| vsts_id         | unsigned bigint, index      | `VSTS_Id`       | required, whole number                 |
| hours           | decimal(6,2)                | `ACT_WORK`      | required, numeric, > 0, ≤ 24           |
| resource_name   | string(150), index          | `ResourceName`  | required                               |
| project_name    | string(150), index          | `Proj_Name`     | required                               |
| area_name       | string(255), index          | `Area_name`     | required                               |
| task_name       | string(500)                 | `TSK_Name`      | required                               |
| iteration_name  | string(255), nullable       | `IterationName` | optional                               |
| work_date       | date, index                 | `ASS Date`      | required, valid date                   |
| status          | string(10), index           | `WFStatusd`     | `Approved` \| `Rejected` (case-insens.)|
| created_at / updated_at | timestamps          |                 |                                        |

Notes:
- No unique key: identical rows in one file are legitimate (spec Assumptions). Duplicates across uploads are
  prevented by date-range replacement (FR-006).
- Text normalisation and canonical spelling: see research R3.
- Local scope `filter(array $filters)` — see [contracts/http-routes.md](contracts/http-routes.md) for parameters.

## rejected_rows → `App\Models\RejectedRow`

| Column     | Type                       | Notes                                                  |
|------------|----------------------------|--------------------------------------------------------|
| id         | bigint PK                  |                                                        |
| upload_id  | FK → uploads, cascadeOnDelete |                                                     |
| row_number | unsigned int               | Spreadsheet row number (header = row 1)                |
| values     | json                       | Raw cell values keyed by source header                 |
| reasons    | json                       | List of messages, e.g. `["ACT_WORK must be a number greater than 0"]` |
| created_at / updated_at | timestamps    |                                                        |

## Validation messages (row level)

| Rule                                  | Message                                           |
|---------------------------------------|---------------------------------------------------|
| VSTS_Id blank / not whole number      | `VSTS_Id must be a whole number`                  |
| ACT_WORK blank / non-numeric / ≤ 0    | `ACT_WORK must be a number greater than 0`        |
| ACT_WORK > 24                         | `ACT_WORK must not be more than 24`               |
| ResourceName / Proj_Name / Area_name / TSK_Name blank | `<Column> is required`            |
| ASS Date blank / unparseable          | `ASS Date is not a valid date`                    |
| WFStatusd not Approved/Rejected       | `WFStatusd must be Approved or Rejected`          |

## File-level refusals

| Condition                         | Message                                                   |
|-----------------------------------|-----------------------------------------------------------|
| Missing columns                   | `Missing required column(s): ACT_WORK, …`                 |
| No non-blank data rows            | `No data rows found`                                      |
| All rows rejected                 | Upload `completed` with 0 imported, 0 replaced (nothing deleted) |
