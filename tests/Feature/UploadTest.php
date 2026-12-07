<?php

use App\Models\RejectedRow;
use App\Models\TimesheetEntry;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
});

function storedHours(): string
{
    return number_format((float) TimesheetEntry::sum('hours'), 2, '.', '');
}

describe('request validation', function () {
    it('redirects guests to the login page', function () {
        auth()->logout();

        $this->post(route('uploads.store'), ['file' => sampleUpload()])->assertRedirect(route('login'));
    });

    it('refuses files that are not spreadsheets', function () {
        $this->actingAs($this->user)
            ->post(route('uploads.store'), ['file' => UploadedFile::fake()->create('timesheet.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('file');

        expect(Upload::count())->toBe(0);
    });

    it('refuses files larger than 10 MB', function () {
        $this->actingAs($this->user)
            ->post(route('uploads.store'), ['file' => UploadedFile::fake()->create('timesheet.csv', 10241, 'text/csv')])
            ->assertSessionHasErrors('file');

        expect(Upload::count())->toBe(0);
    });

    it('requires a file', function () {
        $this->actingAs($this->user)->post(route('uploads.store'))->assertSessionHasErrors('file');
    });
});

describe('importing the sample export', function () {
    it('imports every row of the TimeSheet sheet', function () {
        $response = $this->actingAs($this->user)->post(route('uploads.store'), ['file' => sampleUpload()]);

        $upload = Upload::sole();
        $response->assertRedirect(route('uploads.show', $upload));

        expect($upload->status)->toBe(Upload::STATUS_COMPLETED)
            ->and($upload->user_id)->toBe($this->user->id)
            ->and($upload->original_name)->toBe('Allocation_october_new.xlsx')
            ->and($upload->rows_read)->toBe(253)
            ->and($upload->rows_imported)->toBe(253)
            ->and($upload->rows_rejected)->toBe(0)
            ->and($upload->rows_replaced)->toBe(0)
            ->and($upload->date_from->toDateString())->toBe('2026-10-01')
            ->and($upload->date_to->toDateString())->toBe('2026-10-29')
            ->and(TimesheetEntry::count())->toBe(253)
            ->and(storedHours())->toBe('554.75')
            ->and(TimesheetEntry::where('status', 'Approved')->sum('hours'))->toEqual(550.25);

        Storage::disk('local')->assertExists($upload->stored_path);
    });

    it('replaces the covered dates when the same file is uploaded again', function () {
        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => sampleUpload()]);
        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => sampleUpload()]);

        $second = Upload::latest('id')->first();

        expect($second->rows_imported)->toBe(253)
            ->and($second->rows_replaced)->toBe(253)
            ->and(TimesheetEntry::count())->toBe(253)
            ->and(storedHours())->toBe('554.75')
            ->and(Upload::count())->toBe(2);
    });

    it('reads only the TimeSheet sheet so copied sheets are not double counted', function () {
        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => sampleUpload('Allocation_october_new_multisheet.xlsx')]);

        expect(Upload::sole()->rows_imported)->toBe(253)
            ->and(storedHours())->toBe('554.75');
    });
});

describe('replacement by date range', function () {
    it('keeps rows outside the new file date range', function () {
        TimesheetEntry::factory()->create(['work_date' => '2026-09-30', 'hours' => 3]);
        TimesheetEntry::factory()->create(['work_date' => '2026-10-10', 'hours' => 5]);
        TimesheetEntry::factory()->create(['work_date' => '2026-10-31', 'hours' => 7]);

        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => csvUpload([
            timesheetHeader(),
            timesheetRow(['ASS Date' => '2026-10-01', 'ACT_WORK' => 1]),
            timesheetRow(['ASS Date' => '2026-10-29', 'ACT_WORK' => 2]),
        ])]);

        expect(Upload::sole()->rows_replaced)->toBe(1)
            ->and(TimesheetEntry::whereDate('work_date', '2026-10-10')->exists())->toBeFalse()
            ->and(TimesheetEntry::count())->toBe(4)
            ->and(storedHours())->toBe('13.00');
    });

    it('does not delete anything when every row is rejected', function () {
        TimesheetEntry::factory()->create(['work_date' => '2026-10-10']);

        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => csvUpload([
            timesheetHeader(),
            timesheetRow(['ASS Date' => '2026-10-10', 'ACT_WORK' => 'abc']),
        ])]);

        $upload = Upload::sole();

        expect($upload->status)->toBe(Upload::STATUS_COMPLETED)
            ->and($upload->rows_imported)->toBe(0)
            ->and($upload->rows_rejected)->toBe(1)
            ->and($upload->rows_replaced)->toBe(0)
            ->and($upload->date_from)->toBeNull()
            ->and(TimesheetEntry::count())->toBe(1);
    });
});

describe('row validation', function () {
    it('imports valid rows and reports each rejected row with its reasons', function () {
        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => csvUpload([
            timesheetHeader(),
            timesheetRow(),
            timesheetRow(['ACT_WORK' => 'abc']),
            ['', '', '', '', '', '', '', '', ''],
            timesheetRow(['ResourceName' => '', 'WFStatusd' => 'Pending']),
            timesheetRow(['ACT_WORK' => 1.5]),
        ])]);

        $upload = Upload::sole();
        $rejected = RejectedRow::orderBy('row_number')->get();

        expect($upload->rows_read)->toBe(4)
            ->and($upload->rows_imported)->toBe(2)
            ->and($upload->rows_rejected)->toBe(2)
            ->and(storedHours())->toBe('3.50')
            ->and($rejected->pluck('row_number')->all())->toBe([3, 5])
            ->and($rejected[0]->reasons)->toBe(['ACT_WORK must be a number greater than 0'])
            ->and($rejected[0]->values['ACT_WORK'])->toBe('abc')
            ->and($rejected[1]->reasons)->toBe(['ResourceName is required', 'WFStatusd must be Approved or Rejected']);
    });

    it('refuses a file with missing columns', function () {
        $header = array_values(array_diff(timesheetHeader(), ['ACT_WORK']));

        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => csvUpload([$header, array_fill(0, 8, 'x')])]);

        $upload = Upload::sole();

        expect($upload->status)->toBe(Upload::STATUS_FAILED)
            ->and($upload->error_message)->toBe('Missing required column(s): ACT_WORK')
            ->and(TimesheetEntry::count())->toBe(0);
    });

    it('refuses a file with only a header row', function () {
        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => csvUpload([timesheetHeader()])]);

        expect(Upload::sole()->status)->toBe(Upload::STATUS_FAILED)
            ->and(Upload::sole()->error_message)->toBe('No data rows found');
    });
});

describe('sheet selection and names', function () {
    it('reads the sheet named TimeSheet regardless of case and ignores other sheets', function () {
        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => xlsxUpload([
            'Other' => [timesheetHeader(), timesheetRow(['ACT_WORK' => 8]), timesheetRow(['ACT_WORK' => 8])],
            'timesheet' => [timesheetHeader(), timesheetRow(['ACT_WORK' => 3])],
        ])]);

        expect(Upload::sole()->rows_imported)->toBe(1)
            ->and(storedHours())->toBe('3.00');
    });

    it('falls back to the first sheet when there is no TimeSheet sheet', function () {
        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => xlsxUpload([
            'October' => [timesheetHeader(), timesheetRow(['ACT_WORK' => 4])],
            'Notes' => [['anything']],
        ])]);

        expect(Upload::sole()->rows_imported)->toBe(1)
            ->and(storedHours())->toBe('4.00');
    });

    it('reuses the stored spelling of resource, project and area names', function () {
        TimesheetEntry::factory()->create([
            'work_date' => '2026-09-01',
            'resource_name' => 'Zakaria Elkashef',
            'project_name' => 'OSS-IHF',
            'area_name' => 'OSS-IHF\IHF Support 2026',
        ]);

        $this->actingAs($this->user)->post(route('uploads.store'), ['file' => csvUpload([
            timesheetHeader(),
            timesheetRow(['ResourceName' => 'zakaria  elkashef', 'Proj_Name' => 'oss-ihf', 'Area_name' => 'OSS-IHF\ihf support 2026']),
            timesheetRow(['ResourceName' => 'New Person']),
            timesheetRow(['ResourceName' => 'NEW PERSON']),
        ])]);

        expect(TimesheetEntry::distinct()->pluck('resource_name')->sort()->values()->all())->toBe(['New Person', 'Zakaria Elkashef'])
            ->and(TimesheetEntry::distinct()->pluck('project_name')->all())->toBe(['OSS-IHF'])
            ->and(TimesheetEntry::distinct()->pluck('area_name')->all())->toBe(['OSS-IHF\IHF Support 2026']);
    });
});

it('rolls back everything when the import fails partway', function () {
    TimesheetEntry::factory()->create(['work_date' => '2026-10-29', 'hours' => 5]);

    DB::listen(function ($query) {
        if (str_starts_with(strtolower($query->sql), 'insert into "timesheet_entries"')) {
            throw new RuntimeException('Disk full');
        }
    });

    $this->actingAs($this->user)->post(route('uploads.store'), ['file' => csvUpload([timesheetHeader(), timesheetRow()])]);

    $upload = Upload::sole();

    expect($upload->status)->toBe(Upload::STATUS_FAILED)
        ->and($upload->error_message)->toContain('Disk full')
        ->and(TimesheetEntry::count())->toBe(1)
        ->and(storedHours())->toBe('5.00');
});

describe('history pages', function () {
    it('lists uploads newest first with their counts', function () {
        $older = Upload::factory()->for($this->user)->create(['original_name' => 'september.xlsx', 'created_at' => now()->subDay(), 'rows_imported' => 12]);
        $newer = Upload::factory()->for($this->user)->create(['original_name' => 'october.xlsx', 'rows_imported' => 253]);

        $this->actingAs($this->user)->get(route('uploads.index'))
            ->assertOk()
            ->assertSeeInOrder(['october.xlsx', '253', 'september.xlsx', '12'])
            ->assertSee($this->user->name);
    });

    it('shows the summary and rejected rows of an upload', function () {
        $upload = Upload::factory()->for($this->user)->create(['rows_read' => 3, 'rows_imported' => 2, 'rows_rejected' => 1]);
        $upload->rejectedRows()->create([
            'row_number' => 7,
            'values' => ['ACT_WORK' => 'abc'],
            'reasons' => ['ACT_WORK must be a number greater than 0'],
        ]);

        $this->actingAs($this->user)->get(route('uploads.show', $upload))
            ->assertOk()
            ->assertSee($upload->original_name)
            ->assertSee('ACT_WORK must be a number greater than 0');
    });
});
