<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Reads a single worksheet, selected by index, and ignores all others.
 */
class TimesheetWorkbookImport implements Import, WithMultipleSheets
{
    public const string SHEET_NAME = 'TimeSheet';

    public function __construct(
        private int $sheetIndex = 0,
        public TimesheetSheetImport $sheet = new TimesheetSheetImport,
    ) {}

    /**
     * @return array<int, TimesheetSheetImport>
     */
    public function sheets(): array
    {
        return [$this->sheetIndex => $this->sheet];
    }
}
