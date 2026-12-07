# HTTP Contract: Allocation Timesheet

All routes use the `web` + `auth` middleware (Breeze session login). The Breeze `/dashboard` route is replaced.

| Method | URI                     | Name               | Controller@action              | Returns          |
|--------|-------------------------|--------------------|--------------------------------|------------------|
| GET    | `/uploads`              | `uploads.index`    | `UploadController@index`       | Blade: form + history (paginated 20, newest first) |
| POST   | `/uploads`              | `uploads.store`    | `UploadController@store`       | Redirect → `uploads.show` |
| GET    | `/uploads/{upload}`     | `uploads.show`     | `UploadController@show`        | Blade: summary + rejected rows (paginated 50) |
| GET    | `/dashboard`            | `dashboard`        | `DashboardController@index`    | Blade: dashboard shell + filter options |
| GET    | `/dashboard/data`       | `dashboard.data`   | `DashboardController@data`     | JSON (below)     |
| GET    | `/dashboard/export`     | `dashboard.export` | `DashboardController@export`   | `.xlsx` download |

## POST /uploads — `StoreUploadRequest`

| Field | Rules                                              |
|-------|----------------------------------------------------|
| file  | `required, file, mimes:xlsx,xls,csv, max:10240`    |

- Invalid type/size → back with validation error, nothing stored.
- Valid → file stored on private disk, `Upload` created, import runs; redirect to `uploads.show` with the summary
  (also for file-level refusals, which show `error_message`).
- Another import already running → back with "Another upload is being processed, try again in a moment."

## Filter parameters — `DashboardFilterRequest`

Shared by `/dashboard`, `/dashboard/data` and `/dashboard/export`; also the query string kept in the address bar.

| Param        | Rules                                   | Meaning / default                               |
|--------------|-----------------------------------------|-------------------------------------------------|
| `areas[]`    | array of strings                        | `area_name IN (…)`                              |
| `vsts_ids[]` | array of integers                       | `vsts_id IN (…)`                                |
| `resources[]`| array of strings                        | `resource_name IN (…)`                          |
| `projects[]` | array of strings                        | `project_name IN (…)`                           |
| `statuses[]` | array, each `in:Approved,Rejected`      | absent → `['Approved']`                         |
| `date_from`  | `nullable, date`                        | `work_date >= date_from`                        |
| `date_to`    | `nullable, date, after_or_equal:date_from` | `work_date <= date_to`                       |
| `search`     | `nullable, string, max:100`             | case-insensitive LIKE on resource, task, vsts_id, project, area, iteration |
| `sort`       | `in:work_date,resource_name,vsts_id,task_name,project_name,area_name,iteration_name,hours,status` | default `work_date` |
| `direction`  | `in:asc,desc`                           | default `desc`                                  |
| `page`       | `integer, min:1`                        | default 1                                       |
| `per_page`   | `in:25,50,100`                          | default 25                                      |

Combination: OR within a parameter, AND between parameters (FR-012). Empty arrays = no restriction.

## GET /dashboard/data — response

```json
{
  "cards":   { "total_hours": "550.25", "resources": 12, "tasks": 103 },
  "summary": [ { "resource_name": "Zakaria Elkashef", "hours": "…" } ],
  "charts": {
    "by_area":     [ { "label": "OSS-IHF\\IHF Support 2026", "hours": "318.25" } ],
    "by_resource": [ { "label": "Zakaria Elkashef", "hours": "…" } ]
  },
  "rows": {
    "data": [ { "work_date": "2026-10-29", "resource_name": "…", "vsts_id": 1131681, "task_name": "…",
                "project_name": "…", "area_name": "…", "iteration_name": "…", "hours": "6.00", "status": "Approved" } ],
    "meta": { "current_page": 1, "last_page": 10, "per_page": 25, "total": 248 }
  },
  "total_hours": "550.25"
}
```

- Hours are strings with 2 decimals; `summary` and charts sorted by hours descending.
- `summary` grand total = `cards.total_hours` = `total_hours`.
- Invalid parameters → `422` JSON validation errors.

## GET /dashboard (page) — filter options

The page is rendered with option lists from stored data (all statuses): distinct `area_name`, `resource_name`,
`project_name` (sorted A–Z) and distinct `vsts_id` with one `task_name` (sorted by id), embedded as JSON for the
Alpine component. Initial state is read from the query string.

## GET /dashboard/export

Same parameters (pagination ignored). Response: `timesheet-YYYYMMDD-HHMM.xlsx` with header row
`ASS Date, ResourceName, VSTS_Id, TSK_Name, Proj_Name, Area_name, IterationName, ACT_WORK, WFStatusd`, all filtered
rows in the current sort, a `Total` row (sum of ACT_WORK), then a blank row and the applied filters
(one line per filter, "All" when empty).
