<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Build an uploaded CSV file from rows (the first row is the header).
 *
 * @param  list<list<mixed>>  $rows
 */
function csvUpload(array $rows, string $name = 'timesheet.csv'): UploadedFile
{
    $handle = fopen('php://temp', 'r+');

    foreach ($rows as $row) {
        fputcsv($handle, $row, escape: '');
    }

    rewind($handle);
    $content = stream_get_contents($handle);
    fclose($handle);

    return UploadedFile::fake()->createWithContent($name, $content);
}

/**
 * Build an uploaded .xlsx workbook with the given sheets (sheet title => rows).
 *
 * @param  array<string, list<list<mixed>>>  $sheets
 */
function xlsxUpload(array $sheets, string $name = 'timesheet.xlsx'): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $spreadsheet->removeSheetByIndex(0);

    foreach ($sheets as $title => $rows) {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle($title);
        $sheet->fromArray($rows, null, 'A1', true);
    }

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, $name, null, null, true);
}

/**
 * A copy of a sample export from tests/Fixtures as an uploaded file.
 */
function sampleUpload(string $file = 'Allocation_october_new.xlsx'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sample');
    copy(__DIR__.'/Fixtures/'.$file, $path);

    return new UploadedFile($path, $file, null, null, true);
}

/**
 * The header row of the timesheet export.
 *
 * @return list<string>
 */
function timesheetHeader(): array
{
    return ['VSTS_Id', 'ACT_WORK', 'ResourceName', 'Proj_Name', 'Area_name', 'TSK_Name', 'IterationName', 'ASS Date', 'WFStatusd'];
}

/**
 * A valid export row, with optional overrides keyed by header name.
 *
 * @param  array<string, mixed>  $overrides
 * @return list<mixed>
 */
function timesheetRow(array $overrides = []): array
{
    $row = array_combine(timesheetHeader(), [
        1131681, 2, 'Zakaria Elkashef', 'OSS-IHF', 'OSS-IHF\IHF Support 2026', 'Meeting and Misc',
        'OSS-IHF\IHF Support - 2026', '2026-10-29', 'Approved',
    ]);

    return array_values(array_merge($row, $overrides));
}
