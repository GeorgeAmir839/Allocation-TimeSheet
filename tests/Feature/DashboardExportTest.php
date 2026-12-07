<?php

use App\Models\TimesheetEntry;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->user = User::factory()->create();
});

/**
 * Download the export for the given filters and return its cell values.
 *
 * @param  array<string, mixed>  $query
 * @return list<list<mixed>>
 */
function exportRows(array $query = []): array
{
    $response = test()->actingAs(test()->user)->get(route('dashboard.export', $query))->assertOk();

    expect($response->headers->get('content-disposition'))->toMatch('/attachment; filename=timesheet-\d{8}-\d{4}\.xlsx/');

    return IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, true, false);
}

it('exports every filtered row with a total row and the applied filters', function () {
    Storage::fake('local');
    $this->actingAs($this->user)->post(route('uploads.store'), ['file' => sampleUpload()]);

    $rows = exportRows(['areas' => ['OSS-IHF\IHF Support 2026'], 'sort' => 'hours', 'direction' => 'desc', 'page' => 3, 'per_page' => 25]);
    $expectedCount = TimesheetEntry::where('area_name', 'OSS-IHF\IHF Support 2026')->where('status', 'Approved')->count();

    $header = array_shift($rows);
    $dataRows = array_slice($rows, 0, $expectedCount);
    $totalRow = $rows[$expectedCount];
    $filterLines = array_column(array_slice($rows, $expectedCount + 2), 0);

    expect($header)->toBe(['ASS Date', 'ResourceName', 'VSTS_Id', 'TSK_Name', 'Proj_Name', 'Area_name', 'IterationName', 'ACT_WORK', 'WFStatusd'])
        ->and(collect($dataRows)->pluck(5)->unique()->all())->toBe(['OSS-IHF\IHF Support 2026'])
        ->and(collect($dataRows)->pluck(7)->all())->toBe(collect($dataRows)->pluck(7)->sortDesc()->values()->all())
        ->and($totalRow[0])->toBe('Total')
        ->and((float) $totalRow[7])->toBe(318.25)
        ->and(round(collect($dataRows)->sum(7), 2))->toBe(318.25)
        ->and($filterLines)->toContain('Area: OSS-IHF\IHF Support 2026')
        ->and($filterLines)->toContain('Resource: All')
        ->and($filterLines)->toContain('Status: Approved');
});

it('writes dates as real dates and hours as numbers', function () {
    TimesheetEntry::factory()->create(['work_date' => '2026-10-29', 'hours' => 2.5, 'vsts_id' => 42]);

    $response = $this->actingAs($this->user)->get(route('dashboard.export'))->assertOk();
    $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

    expect($sheet->getCell('A2')->getValue())->toEqual(46324)
        ->and($sheet->getCell('A2')->getFormattedValue())->toBe('2026-10-29')
        ->and($sheet->getCell('C2')->getValue())->toBe(42)
        ->and($sheet->getCell('H2')->getValue())->toBe(2.5);
});

it('exports a header and a zero total when nothing matches', function () {
    TimesheetEntry::factory()->create();

    $rows = exportRows(['resources' => ['Nobody']]);

    expect($rows[1][0])->toBe('Total')
        ->and((float) $rows[1][7])->toBe(0.0);
});

it('redirects guests to the login page', function () {
    $this->get(route('dashboard.export'))->assertRedirect(route('login'));
});
