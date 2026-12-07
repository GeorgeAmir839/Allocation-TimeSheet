<?php

namespace App\Http\Requests;

use App\Models\TimesheetEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardFilterRequest extends FormRequest
{
    public const array PER_PAGE_OPTIONS = [25, 50, 100];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'areas' => ['sometimes', 'array'],
            'areas.*' => ['string', 'max:255'],
            'vsts_ids' => ['sometimes', 'array'],
            'vsts_ids.*' => ['integer', 'min:0'],
            'resources' => ['sometimes', 'array'],
            'resources.*' => ['string', 'max:150'],
            'projects' => ['sometimes', 'array'],
            'projects.*' => ['string', 'max:150'],
            'statuses' => ['sometimes', 'array'],
            'statuses.*' => [Rule::in([TimesheetEntry::STATUS_APPROVED, TimesheetEntry::STATUS_REJECTED])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(TimesheetEntry::SORTABLE)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', Rule::in(self::PER_PAGE_OPTIONS)],
        ];
    }

    /**
     * Validated filters with defaults applied. Status defaults to Approved only.
     *
     * @return array{areas: list<string>, vsts_ids: list<int>, resources: list<string>, projects: list<string>, statuses: list<string>, date_from: string|null, date_to: string|null, search: string, sort: string, direction: string, page: int, per_page: int}
     */
    public function filters(): array
    {
        $validated = $this->validated();
        $list = fn (string $key): array => array_values(array_unique($validated[$key] ?? []));

        return [
            'areas' => $list('areas'),
            'vsts_ids' => array_map('intval', $list('vsts_ids')),
            'resources' => $list('resources'),
            'projects' => $list('projects'),
            'statuses' => $list('statuses') ?: [TimesheetEntry::STATUS_APPROVED],
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
            'search' => (string) ($validated['search'] ?? ''),
            'sort' => $validated['sort'] ?? 'work_date',
            'direction' => $validated['direction'] ?? 'desc',
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? self::PER_PAGE_OPTIONS[0]),
        ];
    }
}
