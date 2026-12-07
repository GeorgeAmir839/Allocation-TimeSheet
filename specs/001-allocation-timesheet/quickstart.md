# Quickstart & Validation: Allocation Timesheet

## Prerequisites

- PHP 8.3+ with `zip`, `xml`, `gd`, `mbstring`, `pdo_mysql`/`pdo_sqlite`; Composer; Node 20+.
- MySQL database configured in `.env` (tests use in-memory SQLite via `phpunit.xml`).

## Setup

```sh
composer install
npm install
php artisan migrate
npm run build          # or: composer run dev
php artisan serve
```

Register a user at `/register` and sign in.

## Automated validation

```sh
php artisan test                 # all tests must pass
vendor/bin/pint --test           # code style
```

Key tests (see [data-model.md](data-model.md) and [contracts/http-routes.md](contracts/http-routes.md)):

| Test area                    | Proves                                                        |
|------------------------------|---------------------------------------------------------------|
| Row parsing (unit)           | Every validation rule and message; date formats; hours rounding |
| Sample import (feature)      | 253 imported, 0 rejected, 554.75 h stored, dates 2026-10-01 → 2026-10-29 |
| Re-upload (feature)          | Second upload replaces 253 rows; totals unchanged (SC-003)    |
| Failed import (feature)      | Exception mid-import → no rows added or removed, upload `failed` |
| Dashboard data (feature)     | Defaults: 550.25 h / 12 / 103; area filter `OSS-IHF\IHF Support 2026` → 318.25 h; OR-within / AND-between; Rejected included → 554.75 |
| Export (feature)             | Row count and total row equal `/dashboard/data` totals        |

## Manual walkthrough

1. Go to **Uploads**, choose `storage/app/samples/Allocation_october_new.xlsx`, submit.
   Expect: 253 read, 253 imported, 0 rejected, 0 replaced, 2026-10-01 → 2026-10-29.
2. Upload the same file again. Expect: 253 imported, **253 replaced**; history shows two entries.
3. Upload `Allocation_october_new 1.xlsx`. Expect: still 253 imported (extra sheets ignored).
4. Upload a `.pdf` or a file > 10 MB. Expect: validation error; no history entry.
5. Open **Dashboard**. Expect cards: 550.25 hours, 12 resources, 103 tasks.
6. Area = `OSS-IHF\IHF Support 2026` → 318.25 h, without a page reload; the URL now holds the filter.
7. Add two resources in that area → only their rows; summary total = card total.
8. Status: tick Rejected as well, clear other filters → 554.75 h.
9. Search "meeting", sort ACT_WORK desc, go to page 2 → filters kept; total row covers all pages.
10. Click **Export** → open the .xlsx; row count and Total match the screen; filters listed at the bottom.
11. Copy the URL into a new tab → same view.
