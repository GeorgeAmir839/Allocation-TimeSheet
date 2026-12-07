<?php

use App\Services\TimesheetRowParser;

const HEADER = ['VSTS_Id', 'ACT_WORK', 'ResourceName', 'Proj_Name', 'Area_name', 'TSK_Name', 'IterationName', 'ASS Date', 'WFStatusd'];

/**
 * @param  array<string, mixed>  $overrides
 * @return list<mixed>
 */
function sampleRow(array $overrides = []): array
{
    $row = array_combine(HEADER, [
        1131681, 6, 'Zakaria Elkashef', 'OSS-IHF', 'OSS-IHF\IHF Support 2026', 'Meeting and Misc',
        'OSS-IHF\IHF Support - 2026', '2026-10-29', 'Approved',
    ]);

    return array_values(array_merge($row, $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array{values: array<string, mixed>|null, reasons: list<string>, raw: array<string, mixed>}
 */
function parseSample(array $overrides = []): array
{
    $parser = new TimesheetRowParser;

    return $parser->parse(sampleRow($overrides), $parser->mapHeaders(HEADER));
}

describe('headers', function () {
    it('maps headers ignoring case, surrounding spaces and column order', function () {
        $parser = new TimesheetRowParser;
        $map = $parser->mapHeaders([' ass date ', 'wfstatusd', 'VSTS_ID', 'act_work', 'RESOURCENAME', 'Proj_Name', 'area_name', 'TSK_name', 'IterationName']);

        expect($map['ass_date'])->toBe(0)
            ->and($map['vsts_id'])->toBe(2)
            ->and($map['iterationname'])->toBe(8)
            ->and($parser->missingColumns($map))->toBe([]);
    });

    it('lists missing columns by their source names', function () {
        $parser = new TimesheetRowParser;
        $map = $parser->mapHeaders(['VSTS_Id', 'ResourceName', 'Proj_Name', 'Area_name', 'TSK_Name', 'IterationName', 'WFStatusd']);

        expect($parser->missingColumns($map))->toBe(['ACT_WORK', 'ASS Date']);
    });
});

describe('valid rows', function () {
    it('normalises a valid row', function () {
        $result = parseSample(['ResourceName' => '  Zakaria   Elkashef ', 'WFStatusd' => ' approved ']);

        expect($result['reasons'])->toBe([])
            ->and($result['values'])->toBe([
                'vsts_id' => 1131681,
                'hours' => 6.0,
                'resource_name' => 'Zakaria Elkashef',
                'project_name' => 'OSS-IHF',
                'area_name' => 'OSS-IHF\IHF Support 2026',
                'task_name' => 'Meeting and Misc',
                'iteration_name' => 'OSS-IHF\IHF Support - 2026',
                'work_date' => '2026-10-29',
                'status' => 'Approved',
            ]);
    });

    it('accepts a missing iteration name', function () {
        $result = parseSample(['IterationName' => null]);

        expect($result['reasons'])->toBe([])
            ->and($result['values']['iteration_name'])->toBeNull();
    });

    it('stores Rejected status rows as valid', function () {
        expect(parseSample(['WFStatusd' => 'REJECTED'])['values']['status'])->toBe('Rejected');
    });

    it('accepts the VSTS id as a whole-number float or string', function (mixed $id) {
        expect(parseSample(['VSTS_Id' => $id])['values']['vsts_id'])->toBe(1131681);
    })->with([1131681.0, '1131681', ' 1131681 ']);

    it('rounds hours to two decimals', function (mixed $input, float $expected) {
        expect(parseSample(['ACT_WORK' => $input])['values']['hours'])->toBe($expected);
    })->with([
        [0.25, 0.25],
        ['1.5', 1.5],
        [1.005, 1.01],
        [2.444, 2.44],
        [24, 24.0],
    ]);

    it('parses dates in the supported formats', function (mixed $input) {
        expect(parseSample(['ASS Date' => $input])['values']['work_date'])->toBe('2026-10-29');
    })->with([
        'DateTime' => [new DateTimeImmutable('2026-10-29 00:00:00')],
        'Excel serial' => [46324],
        'Excel serial float' => [46324.0],
        'ISO text' => ['2026-10-29'],
        'day/month/year' => ['29/10/2026'],
        'day-month-year' => ['29-10-2026'],
        'day.month.year' => ['29.10.2026'],
    ]);
});

describe('invalid rows', function () {
    it('rejects bad VSTS ids', function (mixed $id) {
        expect(parseSample(['VSTS_Id' => $id])['reasons'])->toBe(['VSTS_Id must be a whole number']);
    })->with([null, '', 'abc', 12.5, '12.5']);

    it('rejects hours that are missing, non-numeric, zero or negative', function (mixed $hours) {
        expect(parseSample(['ACT_WORK' => $hours])['reasons'])->toBe(['ACT_WORK must be a number greater than 0']);
    })->with([null, '', 'abc', 0, -1]);

    it('rejects hours above 24', function () {
        expect(parseSample(['ACT_WORK' => 24.01])['reasons'])->toBe(['ACT_WORK must not be more than 24']);
    });

    it('requires the text columns', function (string $column) {
        expect(parseSample([$column => '   '])['reasons'])->toBe(["{$column} is required"]);
    })->with(['ResourceName', 'Proj_Name', 'Area_name', 'TSK_Name']);

    it('rejects invalid dates', function (mixed $date) {
        expect(parseSample(['ASS Date' => $date])['reasons'])->toBe(['ASS Date is not a valid date']);
    })->with([null, '', 'yesterday', '31/02/2026', '2026-13-01']);

    it('rejects unknown statuses', function () {
        expect(parseSample(['WFStatusd' => 'Pending'])['reasons'])->toBe(['WFStatusd must be Approved or Rejected']);
    });

    it('reports every reason for a row and keeps the raw values', function () {
        $result = parseSample(['ACT_WORK' => 'abc', 'ResourceName' => null]);

        expect($result['values'])->toBeNull()
            ->and($result['reasons'])->toBe(['ACT_WORK must be a number greater than 0', 'ResourceName is required'])
            ->and($result['raw']['ACT_WORK'])->toBe('abc')
            ->and($result['raw']['VSTS_Id'])->toBe(1131681);
    });
});

it('detects blank rows', function () {
    $parser = new TimesheetRowParser;

    expect($parser->isBlank([null, '', '  ', null]))->toBeTrue()
        ->and($parser->isBlank([null, 'x']))->toBeFalse();
});
