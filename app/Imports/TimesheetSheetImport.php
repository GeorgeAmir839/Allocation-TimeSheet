<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;

/**
 * Collects the raw cell values of one worksheet.
 */
class TimesheetSheetImport implements ToArray
{
    /**
     * @var list<array<int, mixed>>
     */
    public array $rows = [];

    /**
     * @param  array<int, array<int, mixed>>  $array
     */
    public function array(array $array): void
    {
        $this->rows = array_values($array);
    }
}
