<?php

namespace App\Services;

use App\Imports\TimesheetWorkbookImport;
use App\Models\TimesheetEntry;
use App\Models\Upload;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Imports a stored timesheet export into timesheet_entries, replacing earlier rows for the dates it covers.
 */
class TimesheetImportService
{
    private const int CHUNK_SIZE = 500;

    /**
     * Columns whose spelling is unified case-insensitively with rows already stored.
     *
     * @var list<string>
     */
    private const array CANONICAL_COLUMNS = ['resource_name', 'project_name', 'area_name'];

    public function __construct(private TimesheetRowParser $parser) {}

    /**
     * Import the upload's stored file. File-level problems and unexpected errors mark the upload as failed.
     *
     * @throws LockTimeoutException when another import is already running
     */
    public function import(Upload $upload, string $disk = 'local'): Upload
    {
        return Cache::lock('timesheet-import', 120)->block(10, function () use ($upload, $disk): Upload {
            try {
                $this->importRows($upload, $this->readRows($upload->stored_path, $disk));
            } catch (TimesheetImportException $exception) {
                $upload->update(['status' => Upload::STATUS_FAILED, 'error_message' => $exception->getMessage()]);
            } catch (Throwable $exception) {
                report($exception);
                $upload->update(['status' => Upload::STATUS_FAILED, 'error_message' => 'Import failed: '.$exception->getMessage()]);
            }

            return $upload->refresh();
        });
    }

    /**
     * Raw rows of the "TimeSheet" sheet, or of the first sheet when there is none.
     *
     * @return list<array<int, mixed>>
     */
    private function readRows(string $path, string $disk): array
    {
        $import = new TimesheetWorkbookImport($this->sheetIndex(Storage::disk($disk)->path($path)));
        Excel::import($import, $path, $disk);

        return $import->sheet->rows;
    }

    /**
     * Index of the sheet named "TimeSheet" (any case), or 0 when there is none.
     */
    private function sheetIndex(string $absolutePath): int
    {
        try {
            $names = IOFactory::createReaderForFile($absolutePath)->listWorksheetNames($absolutePath);
        } catch (Throwable) {
            return 0;
        }

        foreach ($names as $index => $name) {
            if (strcasecmp(trim($name), TimesheetWorkbookImport::SHEET_NAME) === 0) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * @param  list<array<int, mixed>>  $rows
     *
     * @throws TimesheetImportException
     */
    private function importRows(Upload $upload, array $rows): void
    {
        $map = $this->parser->mapHeaders(array_shift($rows) ?? []);
        $missing = $this->parser->missingColumns($map);

        if ($missing !== []) {
            throw new TimesheetImportException('Missing required column(s): '.implode(', ', $missing));
        }

        $valid = [];
        $rejected = [];
        $rowsRead = 0;

        foreach ($rows as $index => $row) {
            if ($this->parser->isBlank($row)) {
                continue;
            }

            $rowsRead++;
            $result = $this->parser->parse($row, $map);

            if ($result['values'] === null) {
                $rejected[] = ['row_number' => $index + 2, 'values' => $result['raw'], 'reasons' => $result['reasons']];
            } else {
                $valid[] = $result['values'];
            }
        }

        if ($rowsRead === 0) {
            throw new TimesheetImportException('No data rows found');
        }

        $valid = $this->applyCanonicalSpelling($valid);
        $dates = array_column($valid, 'work_date');
        $dateFrom = $dates === [] ? null : min($dates);
        $dateTo = $dates === [] ? null : max($dates);

        DB::transaction(function () use ($upload, $valid, $rejected, $rowsRead, $dateFrom, $dateTo): void {
            $replaced = 0;
            $now = now();

            if ($valid !== []) {
                $replaced = TimesheetEntry::query()->whereBetween('work_date', [$dateFrom, $dateTo])->delete();

                foreach (array_chunk($valid, self::CHUNK_SIZE) as $chunk) {
                    TimesheetEntry::insert(array_map(fn (array $values): array => $values + [
                        'upload_id' => $upload->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $chunk));
                }
            }

            foreach (array_chunk($rejected, self::CHUNK_SIZE) as $chunk) {
                $upload->rejectedRows()->insert(array_map(fn (array $row): array => [
                    'upload_id' => $upload->id,
                    'row_number' => $row['row_number'],
                    'values' => json_encode($row['values']),
                    'reasons' => json_encode($row['reasons']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk));
            }

            $upload->update([
                'status' => Upload::STATUS_COMPLETED,
                'rows_read' => $rowsRead,
                'rows_imported' => count($valid),
                'rows_rejected' => count($rejected),
                'rows_replaced' => $replaced,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'error_message' => null,
            ]);
        });
    }

    /**
     * Reuse the stored spelling (or the first spelling in the file) for names that differ only by case.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function applyCanonicalSpelling(array $rows): array
    {
        foreach (self::CANONICAL_COLUMNS as $column) {
            $spellings = [];

            foreach (TimesheetEntry::query()->distinct()->pluck($column) as $existing) {
                $spellings[mb_strtolower($existing)] ??= $existing;
            }

            foreach ($rows as $index => $row) {
                $key = mb_strtolower($row[$column]);
                $spellings[$key] ??= $row[$column];
                $rows[$index][$column] = $spellings[$key];
            }
        }

        return $rows;
    }
}
