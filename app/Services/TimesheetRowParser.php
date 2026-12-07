<?php

namespace App\Services;

use App\Models\TimesheetEntry;
use DateTimeImmutable;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Maps the timesheet export's header row and validates / normalises its data rows.
 */
class TimesheetRowParser
{
    /**
     * Normalised header key => header name as it appears in the export.
     *
     * @var array<string, string>
     */
    public const array COLUMNS = [
        'vsts_id' => 'VSTS_Id',
        'act_work' => 'ACT_WORK',
        'resourcename' => 'ResourceName',
        'proj_name' => 'Proj_Name',
        'area_name' => 'Area_name',
        'tsk_name' => 'TSK_Name',
        'iterationname' => 'IterationName',
        'ass_date' => 'ASS Date',
        'wfstatusd' => 'WFStatusd',
    ];

    /**
     * Text date formats accepted for ASS Date, tried in order (day first).
     *
     * @var list<string>
     */
    private const array DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'];

    /**
     * Map known columns to their position in the header row.
     *
     * @param  array<int, mixed>  $headerRow
     * @return array<string, int>
     */
    public function mapHeaders(array $headerRow): array
    {
        $map = [];

        foreach ($headerRow as $index => $header) {
            $key = $this->normaliseHeader($header);

            if (isset(self::COLUMNS[$key]) && ! isset($map[$key])) {
                $map[$key] = $index;
            }
        }

        return $map;
    }

    /**
     * Required columns missing from a header map, by their export names.
     *
     * @param  array<string, int>  $map
     * @return list<string>
     */
    public function missingColumns(array $map): array
    {
        return array_values(array_diff_key(self::COLUMNS, $map));
    }

    /**
     * Whether every cell of the row is empty.
     *
     * @param  array<int, mixed>  $row
     */
    public function isBlank(array $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== null && trim((string) $this->scalar($cell)) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate and normalise one data row.
     *
     * @param  array<int, mixed>  $row
     * @param  array<string, int>  $map
     * @return array{values: array{vsts_id: int, hours: float, resource_name: string, project_name: string, area_name: string, task_name: string, iteration_name: string|null, work_date: string, status: string}|null, reasons: list<string>, raw: array<string, mixed>}
     */
    public function parse(array $row, array $map): array
    {
        $raw = [];

        foreach (self::COLUMNS as $key => $label) {
            $raw[$label] = $this->scalar($row[$map[$key]] ?? null);
        }

        $cell = fn (string $key): mixed => $row[$map[$key]] ?? null;
        $reasons = [];

        $vstsId = $this->wholeNumber($cell('vsts_id'));
        if ($vstsId === null) {
            $reasons[] = 'VSTS_Id must be a whole number';
        }

        $hours = $this->number($cell('act_work'));
        if ($hours === null || $hours <= 0) {
            $reasons[] = 'ACT_WORK must be a number greater than 0';
        } elseif ($hours > 24) {
            $reasons[] = 'ACT_WORK must not be more than 24';
        }

        $text = [];
        foreach (['resourcename' => 'resource_name', 'proj_name' => 'project_name', 'area_name' => 'area_name', 'tsk_name' => 'task_name'] as $key => $field) {
            $text[$field] = $this->text($cell($key));

            if ($text[$field] === null) {
                $reasons[] = self::COLUMNS[$key].' is required';
            }
        }

        $workDate = $this->date($cell('ass_date'));
        if ($workDate === null) {
            $reasons[] = 'ASS Date is not a valid date';
        }

        $status = $this->status($cell('wfstatusd'));
        if ($status === null) {
            $reasons[] = 'WFStatusd must be Approved or Rejected';
        }

        if ($reasons !== []) {
            return ['values' => null, 'reasons' => $reasons, 'raw' => $raw];
        }

        return [
            'values' => [
                'vsts_id' => $vstsId,
                'hours' => round($hours, 2),
                'resource_name' => $text['resource_name'],
                'project_name' => $text['project_name'],
                'area_name' => $text['area_name'],
                'task_name' => $text['task_name'],
                'iteration_name' => $this->text($cell('iterationname')),
                'work_date' => $workDate,
                'status' => $status,
            ],
            'reasons' => [],
            'raw' => $raw,
        ];
    }

    /**
     * Trim and collapse internal whitespace; empty strings become null.
     */
    public function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $this->scalar($value)));

        return $text === '' ? null : $text;
    }

    private function normaliseHeader(mixed $header): string
    {
        return (string) preg_replace('/\s+/u', '_', strtolower(trim((string) $this->scalar($header))));
    }

    private function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (is_float($value)) {
            return $value >= 0 && floor($value) === $value ? (int) $value : null;
        }

        if (is_string($value) && preg_match('/^\d+$/', trim($value))) {
            return (int) trim($value);
        }

        return null;
    }

    private function number(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (float) trim($value);
        }

        return null;
    }

    private function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            $serial = (float) $value;

            if ($serial < 1) {
                return null;
            }

            try {
                return ExcelDate::excelToDateTimeObject($serial)->format('Y-m-d');
            } catch (Throwable) {
                return null;
            }
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        foreach (self::DATE_FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, trim($value));

            if ($date !== false && $date->format($format) === trim($value)) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function status(mixed $value): ?string
    {
        return match (strtolower($this->text($value) ?? '')) {
            'approved' => TimesheetEntry::STATUS_APPROVED,
            'rejected' => TimesheetEntry::STATUS_REJECTED,
            default => null,
        };
    }

    private function scalar(mixed $value): mixed
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : $value;
    }
}
