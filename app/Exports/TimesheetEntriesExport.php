<?php

namespace App\Exports;

use App\Models\TimesheetEntry;
use App\Services\DashboardService;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * All rows matching the dashboard filters, followed by a total row and the applied filters.
 *
 * @implements WithMapping<TimesheetEntry>
 */
class TimesheetEntriesExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithMapping
{
    /**
     * Filter parameter => label shown in the filters block.
     *
     * @var array<string, string>
     */
    private const array FILTER_LABELS = [
        'areas' => 'Area',
        'vsts_ids' => 'VSTS_Id',
        'resources' => 'Resource',
        'projects' => 'Project',
        'statuses' => 'Status',
    ];

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(private array $filters, private DashboardService $dashboard) {}

    /**
     * @return Builder<TimesheetEntry>
     */
    public function query(): Builder
    {
        return $this->dashboard->query($this->filters)
            ->sorted($this->filters['sort'] ?? 'work_date', $this->filters['direction'] ?? 'desc');
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return ['ASS Date', 'ResourceName', 'VSTS_Id', 'TSK_Name', 'Proj_Name', 'Area_name', 'IterationName', 'ACT_WORK', 'WFStatusd'];
    }

    /**
     * @param  TimesheetEntry  $row
     * @return list<mixed>
     */
    public function map($row): array
    {
        return [
            ExcelDate::dateTimeToExcel($row->work_date),
            $row->resource_name,
            $row->vsts_id,
            $row->task_name,
            $row->project_name,
            $row->area_name,
            $row->iteration_name,
            (float) $row->hours,
            $row->status,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_DATE_YYYYMMDD,
            'H' => '0.00',
        ];
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $totalRow = $sheet->getHighestDataRow('A') + 1;

                $sheet->setCellValue("A{$totalRow}", 'Total');
                $sheet->setCellValue("H{$totalRow}", (float) $this->dashboard->totalHours($this->filters));
                $sheet->getStyle("A{$totalRow}:I{$totalRow}")->getFont()->setBold(true);
                $sheet->getStyle("H{$totalRow}")->getNumberFormat()->setFormatCode('0.00');

                $line = $totalRow + 2;
                $sheet->setCellValue("A{$line}", 'Filters');
                $sheet->getStyle("A{$line}")->getFont()->setBold(true);

                foreach ($this->filterLines() as $text) {
                    $line++;
                    $sheet->setCellValueExplicit("A{$line}", $text, 's');
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    private function filterLines(): array
    {
        $lines = [];

        foreach (self::FILTER_LABELS as $key => $label) {
            $values = $this->filters[$key] ?? [];
            $lines[] = $label.': '.($values === [] ? 'All' : implode(', ', $values));
        }

        $from = $this->filters['date_from'] ?? null;
        $to = $this->filters['date_to'] ?? null;
        $lines[] = 'Dates: '.($from || $to ? ($from ?? '…').' to '.($to ?? '…') : 'All');
        $lines[] = 'Search: '.(($this->filters['search'] ?? '') === '' ? '—' : $this->filters['search']);

        return $lines;
    }
}
