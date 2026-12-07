<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TimesheetEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'upload_id',
    'vsts_id',
    'hours',
    'resource_name',
    'project_name',
    'area_name',
    'task_name',
    'iteration_name',
    'work_date',
    'status',
])]
class TimesheetEntry extends Model
{
    /** @use HasFactory<TimesheetEntryFactory> */
    use HasFactory;

    public const string STATUS_APPROVED = 'Approved';

    public const string STATUS_REJECTED = 'Rejected';

    /**
     * Columns the rows table can be sorted by.
     *
     * @var list<string>
     */
    public const array SORTABLE = [
        'work_date', 'resource_name', 'vsts_id', 'task_name', 'project_name', 'area_name', 'iteration_name', 'hours', 'status',
    ];

    /**
     * Multi-value filter parameter => column.
     *
     * @var array<string, string>
     */
    public const array LIST_FILTERS = [
        'areas' => 'area_name',
        'vsts_ids' => 'vsts_id',
        'resources' => 'resource_name',
        'projects' => 'project_name',
        'statuses' => 'status',
    ];

    /**
     * Columns matched by the free-text search.
     *
     * @var list<string>
     */
    private const array SEARCHABLE = ['resource_name', 'task_name', 'vsts_id', 'project_name', 'area_name', 'iteration_name'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vsts_id' => 'integer',
            'hours' => 'decimal:2',
        ];
    }

    /**
     * The work date is always stored as a plain Y-m-d string so range comparisons behave the same on every database.
     *
     * @return Attribute<CarbonImmutable|null, mixed>
     */
    protected function workDate(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?CarbonImmutable => $value === null ? null : CarbonImmutable::parse($value)->startOfDay(),
            set: fn (mixed $value): ?string => $value === null ? null : CarbonImmutable::parse($value)->toDateString(),
        );
    }

    /**
     * Apply dashboard filters: OR within one filter, AND between filters, plus date range and free-text search.
     *
     * @param  Builder<TimesheetEntry>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        foreach (self::LIST_FILTERS as $parameter => $column) {
            if (! empty($filters[$parameter])) {
                $query->whereIn($column, $filters[$parameter]);
            }
        }

        if (! empty($filters['date_from'])) {
            $query->where('work_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->where('work_date', '<=', $filters['date_to']);
        }

        if (isset($filters['search']) && trim($filters['search']) !== '') {
            $term = '%'.addcslashes(trim($filters['search']), '\\%_').'%';

            $query->where(function (Builder $query) use ($term): void {
                foreach (self::SEARCHABLE as $column) {
                    $query->orWhere($column, 'like', $term);
                }
            });
        }
    }

    /**
     * Order by an allowed column, with the id as a stable tie-breaker.
     *
     * @param  Builder<TimesheetEntry>  $query
     */
    #[Scope]
    protected function sorted(Builder $query, string $column = 'work_date', string $direction = 'desc'): void
    {
        $column = in_array($column, self::SORTABLE, true) ? $column : 'work_date';
        $direction = $direction === 'asc' ? 'asc' : 'desc';

        $query->orderBy($column, $direction)->orderBy('id', $direction);
    }

    /**
     * @return BelongsTo<Upload, $this>
     */
    public function upload(): BelongsTo
    {
        return $this->belongsTo(Upload::class);
    }
}
