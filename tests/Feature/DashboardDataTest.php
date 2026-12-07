<?php

use App\Models\TimesheetEntry;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->user = User::factory()->create();
});

/**
 * @param  array<string, mixed>  $query
 */
function dashboardData(array $query = []): TestResponse
{
    return test()->actingAs(test()->user)->getJson(route('dashboard.data', $query));
}

describe('with the sample export imported', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => sampleUpload()]);
    });

    it('shows approved rows only by default', function () {
        $response = dashboardData()->assertOk();

        expect($response->json('cards'))->toBe(['total_hours' => '550.25', 'resources' => 12, 'tasks' => 103])
            ->and($response->json('total_hours'))->toBe('550.25')
            ->and($response->json('rows.meta.total'))->toBe(248);
    });

    it('returns hours per area matching the reference figures', function () {
        expect(dashboardData()->json('charts.by_area'))->toBe([
            ['label' => 'OSS-IHF\IHF Support 2026', 'hours' => '318.25'],
            ['label' => 'Credit Agricole Portal Revamp\Website Enhancements', 'hours' => '127.50'],
            ['label' => 'Credit Agricole Portal Revamp\Support 2026', 'hours' => '52.50'],
            ['label' => 'Credit Agricole Portal Revamp\Support 2027', 'hours' => '52.00'],
        ]);
    });

    it('keeps the per-resource summary consistent with the cards', function () {
        $response = dashboardData();
        $summaryTotal = collect($response->json('summary'))->sum(fn (array $row): float => (float) $row['hours']);

        expect($response->json('summary'))->toHaveCount(12)
            ->and(number_format($summaryTotal, 2, '.', ''))->toBe('550.25')
            ->and($response->json('charts.by_resource'))->toBe(
                collect($response->json('summary'))->map(fn (array $row): array => ['label' => $row['resource_name'], 'hours' => $row['hours']])->all()
            );
    });

    it('filters by area', function () {
        expect(dashboardData(['areas' => ['OSS-IHF\IHF Support 2026']])->json('cards.total_hours'))->toBe('318.25');
    });

    it('includes rejected rows when asked', function () {
        $response = dashboardData(['statuses' => ['Approved', 'Rejected']]);

        expect($response->json('cards.total_hours'))->toBe('554.75')
            ->and($response->json('rows.meta.total'))->toBe(253);
    });
});

describe('filter combinations', function () {
    beforeEach(function () {
        TimesheetEntry::factory()->create(['resource_name' => 'Ann', 'area_name' => 'Area A', 'project_name' => 'P1', 'vsts_id' => 1, 'hours' => 1, 'work_date' => '2026-10-01']);
        TimesheetEntry::factory()->create(['resource_name' => 'Ben', 'area_name' => 'Area A', 'project_name' => 'P1', 'vsts_id' => 2, 'hours' => 2, 'work_date' => '2026-10-05']);
        TimesheetEntry::factory()->create(['resource_name' => 'Cat', 'area_name' => 'Area A', 'project_name' => 'P2', 'vsts_id' => 3, 'hours' => 4, 'work_date' => '2026-10-10']);
        TimesheetEntry::factory()->create(['resource_name' => 'Ann', 'area_name' => 'Area B', 'project_name' => 'P2', 'vsts_id' => 1, 'hours' => 8, 'work_date' => '2026-10-15']);
        TimesheetEntry::factory()->rejected()->create(['resource_name' => 'Ann', 'area_name' => 'Area A', 'project_name' => 'P1', 'vsts_id' => 1, 'hours' => 16, 'work_date' => '2026-10-20']);
    });

    it('applies no restriction without filters except the approved status', function () {
        expect(dashboardData()->json('cards'))->toBe(['total_hours' => '15.00', 'resources' => 3, 'tasks' => 3]);
    });

    it('treats empty arrays as no restriction', function () {
        expect(dashboardData(['areas' => [], 'resources' => []])->json('cards.total_hours'))->toBe('15.00');
    });

    it('combines values within one filter with OR', function () {
        expect(dashboardData(['resources' => ['Ann', 'Ben']])->json('cards.total_hours'))->toBe('11.00');
    });

    it('combines different filters with AND', function () {
        expect(dashboardData(['areas' => ['Area A'], 'resources' => ['Ann', 'Cat']])->json('cards'))
            ->toBe(['total_hours' => '5.00', 'resources' => 2, 'tasks' => 2]);
    });

    it('filters by VSTS id and project', function () {
        expect(dashboardData(['vsts_ids' => [1]])->json('cards.total_hours'))->toBe('9.00')
            ->and(dashboardData(['projects' => ['P2']])->json('cards.total_hours'))->toBe('12.00');
    });

    it('filters by an inclusive date range', function () {
        expect(dashboardData(['date_from' => '2026-10-05', 'date_to' => '2026-10-10'])->json('cards.total_hours'))->toBe('6.00')
            ->and(dashboardData(['date_from' => '2026-10-10'])->json('cards.total_hours'))->toBe('12.00')
            ->and(dashboardData(['date_to' => '2026-10-01'])->json('cards.total_hours'))->toBe('1.00');
    });

    it('can show rejected rows only', function () {
        expect(dashboardData(['statuses' => ['Rejected']])->json('cards.total_hours'))->toBe('16.00');
    });

    it('returns zeros and empty lists when nothing matches', function () {
        $response = dashboardData(['resources' => ['Nobody']]);

        expect($response->json('cards'))->toBe(['total_hours' => '0.00', 'resources' => 0, 'tasks' => 0])
            ->and($response->json('summary'))->toBe([])
            ->and($response->json('charts.by_area'))->toBe([])
            ->and($response->json('rows.data'))->toBe([])
            ->and($response->json('total_hours'))->toBe('0.00');
    });
});

describe('rows table', function () {
    it('searches case-insensitively across text columns and the VSTS id', function () {
        TimesheetEntry::factory()->create(['task_name' => 'Weekly Meeting', 'vsts_id' => 111]);
        TimesheetEntry::factory()->create(['task_name' => 'Build page', 'resource_name' => 'Meetra Smith', 'vsts_id' => 222]);
        TimesheetEntry::factory()->create(['task_name' => 'Deploy', 'resource_name' => 'Other', 'area_name' => 'X', 'project_name' => 'Y', 'iteration_name' => 'Z', 'vsts_id' => 98765]);

        expect(dashboardData(['search' => 'MEET'])->json('rows.meta.total'))->toBe(2)
            ->and(dashboardData(['search' => '9876'])->json('rows.meta.total'))->toBe(1);
    });

    it('sorts by date newest first by default and by any allowed column', function () {
        TimesheetEntry::factory()->create(['work_date' => '2026-10-02', 'hours' => 5, 'resource_name' => 'Bob']);
        TimesheetEntry::factory()->create(['work_date' => '2026-10-09', 'hours' => 1, 'resource_name' => 'Amy']);
        TimesheetEntry::factory()->create(['work_date' => '2026-10-05', 'hours' => 3, 'resource_name' => 'Cid']);

        expect(collect(dashboardData()->json('rows.data'))->pluck('work_date')->all())->toBe(['2026-10-09', '2026-10-05', '2026-10-02'])
            ->and(collect(dashboardData(['sort' => 'hours', 'direction' => 'desc'])->json('rows.data'))->pluck('hours')->all())->toBe(['5.00', '3.00', '1.00'])
            ->and(collect(dashboardData(['sort' => 'resource_name', 'direction' => 'asc'])->json('rows.data'))->pluck('resource_name')->all())->toBe(['Amy', 'Bob', 'Cid']);
    });

    it('paginates and totals hours across all pages', function () {
        TimesheetEntry::factory()->count(30)->create(['hours' => 1.5]);

        $page2 = dashboardData(['page' => 2, 'per_page' => 25]);

        expect($page2->json('rows.data'))->toHaveCount(5)
            ->and($page2->json('rows.meta'))->toBe(['current_page' => 2, 'last_page' => 2, 'per_page' => 25, 'total' => 30])
            ->and($page2->json('total_hours'))->toBe('45.00')
            ->and(dashboardData(['per_page' => 50])->json('rows.data'))->toHaveCount(30);
    });

    it('returns each row with all table columns', function () {
        TimesheetEntry::factory()->create([
            'work_date' => '2026-10-29', 'resource_name' => 'Ann', 'vsts_id' => 42, 'task_name' => 'Task',
            'project_name' => 'P', 'area_name' => 'P\A', 'iteration_name' => 'P\I', 'hours' => 2.5,
        ]);

        expect(dashboardData()->json('rows.data.0'))->toBe([
            'work_date' => '2026-10-29', 'resource_name' => 'Ann', 'vsts_id' => 42, 'task_name' => 'Task',
            'project_name' => 'P', 'area_name' => 'P\A', 'iteration_name' => 'P\I', 'hours' => '2.50', 'status' => 'Approved',
        ]);
    });

    it('rejects invalid parameters', function (array $query) {
        dashboardData($query)->assertUnprocessable();
    })->with([
        'unknown sort column' => [['sort' => 'password']],
        'bad direction' => [['direction' => 'up']],
        'bad page size' => [['per_page' => 10]],
        'end before start' => [['date_from' => '2026-10-10', 'date_to' => '2026-10-01']],
        'unknown status' => [['statuses' => ['Pending']]],
        'non-numeric VSTS id' => [['vsts_ids' => ['abc']]],
    ]);
});

it('requires authentication', function () {
    $this->getJson(route('dashboard.data'))->assertUnauthorized();
});
