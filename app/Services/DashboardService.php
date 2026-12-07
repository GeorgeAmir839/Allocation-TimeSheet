<?php

namespace App\Services;

use App\Models\TimesheetEntry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds every dashboard figure from the same filtered query so cards, tables, charts and totals always agree.
 */
class DashboardService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     cards: array{total_hours: string, resources: int, tasks: int},
     *     summary: list<array{resource_name: string, hours: string}>,
     *     charts: array{by_area: list<array{label: string, hours: string}>, by_resource: list<array{label: string, hours: string}>},
     *     rows: array{data: list<array<string, mixed>>, meta: array{current_page: int, last_page: int, per_page: int, total: int}},
     *     total_hours: string
     * }
     */
    public function data(array $filters): array
    {
        $totals = $this->query($filters)
            ->toBase()
            ->selectRaw('COALESCE(SUM(hours), 0) as total_hours, COUNT(DISTINCT resource_name) as resources, COUNT(DISTINCT vsts_id) as tasks')
            ->first();

        $summary = array_map(
            fn (array $row): array => ['resource_name' => $row['label'], 'hours' => $row['hours']],
            $this->hoursBy('resource_name', $filters),
        );

        $rows = $this->query($filters)
            ->sorted($filters['sort'] ?? 'work_date', $filters['direction'] ?? 'desc')
            ->paginate(perPage: $filters['per_page'] ?? 25, page: $filters['page'] ?? 1);

        $totalHours = self::hours($totals->total_hours);

        return [
            'cards' => [
                'total_hours' => $totalHours,
                'resources' => (int) $totals->resources,
                'tasks' => (int) $totals->tasks,
            ],
            'summary' => $summary,
            'charts' => [
                'by_area' => $this->hoursBy('area_name', $filters),
                'by_resource' => array_map(fn (array $row): array => ['label' => $row['resource_name'], 'hours' => $row['hours']], $summary),
            ],
            'rows' => [
                'data' => array_map(self::row(...), $rows->items()),
                'meta' => [
                    'current_page' => $rows->currentPage(),
                    'last_page' => $rows->lastPage(),
                    'per_page' => $rows->perPage(),
                    'total' => $rows->total(),
                ],
            ],
            'total_hours' => $totalHours,
        ];
    }

    /**
     * Total hours for the filters, as a 2-decimal string.
     *
     * @param  array<string, mixed>  $filters
     */
    public function totalHours(array $filters): string
    {
        return self::hours($this->query($filters)->sum('hours'));
    }

    /**
     * Distinct values for the filter dropdowns, taken from all stored rows.
     *
     * @return array{areas: list<string>, resources: list<string>, projects: list<string>, tasks: list<array{value: string, label: string}>}
     */
    public function filterOptions(): array
    {
        $distinct = fn (string $column): array => TimesheetEntry::query()->distinct()->orderBy($column)->pluck($column)->all();

        $tasks = TimesheetEntry::query()
            ->toBase()
            ->select('vsts_id')
            ->selectRaw('MIN(task_name) as task_name')
            ->groupBy('vsts_id')
            ->orderBy('vsts_id')
            ->get()
            ->map(fn (object $task): array => ['value' => (string) $task->vsts_id, 'label' => $task->vsts_id.' – '.$task->task_name])
            ->all();

        return [
            'areas' => $distinct('area_name'),
            'resources' => $distinct('resource_name'),
            'projects' => $distinct('project_name'),
            'tasks' => $tasks,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<TimesheetEntry>
     */
    public function query(array $filters): Builder
    {
        return TimesheetEntry::query()->filter($filters);
    }

    /**
     * Format an hours value with two decimals.
     */
    public static function hours(mixed $value): string
    {
        return number_format(round((float) $value, 2), 2, '.', '');
    }

    /**
     * @return array{work_date: string, resource_name: string, vsts_id: int, task_name: string, project_name: string, area_name: string, iteration_name: string|null, hours: string, status: string}
     */
    public static function row(TimesheetEntry $entry): array
    {
        return [
            'work_date' => $entry->work_date->toDateString(),
            'resource_name' => $entry->resource_name,
            'vsts_id' => $entry->vsts_id,
            'task_name' => $entry->task_name,
            'project_name' => $entry->project_name,
            'area_name' => $entry->area_name,
            'iteration_name' => $entry->iteration_name,
            'hours' => self::hours($entry->hours),
            'status' => $entry->status,
        ];
    }

    /**
     * Hours grouped by a column, largest first.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{label: string, hours: string}>
     */
    private function hoursBy(string $column, array $filters): array
    {
        return $this->query($filters)
            ->toBase()
            ->select($column)
            ->selectRaw('SUM(hours) as total_hours')
            ->groupBy($column)
            ->orderByDesc('total_hours')
            ->orderBy($column)
            ->get()
            ->map(fn (object $row): array => ['label' => $row->{$column}, 'hours' => self::hours($row->total_hours)])
            ->all();
    }
}
