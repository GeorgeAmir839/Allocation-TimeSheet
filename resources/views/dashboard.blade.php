@php
    $columns = [
        'work_date' => 'ASS Date',
        'resource_name' => 'ResourceName',
        'vsts_id' => 'VSTS_Id',
        'task_name' => 'TSK_Name',
        'project_name' => 'Proj_Name',
        'area_name' => 'Area_name',
        'iteration_name' => 'IterationName',
        'hours' => 'ACT_WORK',
        'status' => 'WFStatusd',
    ];
    $inputClasses = 'w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-8"
         x-data="dashboard({ dataUrl: @js(route('dashboard.data')), exportUrl: @js(route('dashboard.export')), initial: @js($filters) })">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Filters --}}
            <section class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-4 sm:p-6 space-y-4" aria-label="{{ __('Filters') }}">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <x-multi-select :label="__('Area (Area_name)')" :options="$options['areas']" model="filters.areas" />
                    <x-multi-select :label="__('Task (VSTS_Id)')" :options="$options['tasks']" model="filters.vsts_ids" />
                    <x-multi-select :label="__('Resource (ResourceName)')" :options="$options['resources']" model="filters.resources" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
                    <label class="block">
                        <span class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">{{ __('From') }}</span>
                        <input type="date" x-model="filters.date_from" class="{{ $inputClasses }}">
                    </label>
                    <label class="block">
                        <span class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">{{ __('To') }}</span>
                        <input type="date" x-model="filters.date_to" :min="filters.date_from" class="{{ $inputClasses }}">
                    </label>
                    <x-multi-select :label="__('Project (Proj_Name)')" :options="$options['projects']" model="filters.projects" />
                    <fieldset>
                        <legend class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">{{ __('Status (WFStatusd)') }}</legend>
                        <div class="flex gap-4 py-2 text-sm text-gray-800 dark:text-gray-200">
                            @foreach (['Approved', 'Rejected'] as $status)
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" value="{{ $status }}" x-model="filters.statuses" class="rounded border-gray-300 dark:border-gray-600 text-indigo-600">
                                    {{ __($status) }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="flex gap-2 sm:justify-end lg:col-span-1">
                        <x-secondary-button type="button" x-show="hasActiveFilters" x-cloak @click="clearFilters()">{{ __('Clear filters') }}</x-secondary-button>
                        <a :href="exportHref"
                           class="inline-flex items-center px-4 py-2 bg-gray-800 dark:bg-gray-200 border border-transparent rounded-md font-semibold text-xs text-white dark:text-gray-800 uppercase tracking-widest hover:bg-gray-700 dark:hover:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 dark:focus:ring-offset-gray-800 transition">
                            {{ __('Export') }}
                        </a>
                    </div>
                </div>
            </section>

            <div x-show="error" x-cloak class="rounded-md bg-red-50 dark:bg-red-900/30 p-4 text-sm text-red-800 dark:text-red-300" x-text="error"></div>

            {{-- Cards --}}
            <section class="grid grid-cols-1 sm:grid-cols-3 gap-4" :class="loading && 'opacity-60 transition-opacity'">
                @foreach (['total_hours' => __('Total hours'), 'resources' => __('Resources'), 'tasks' => __('Tasks (distinct VSTS_Id)')] as $key => $label)
                    <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-5">
                        <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $label }}</div>
                        <div class="mt-2 text-3xl font-semibold text-gray-900 dark:text-gray-100 tabular-nums"
                             x-text="data ? {{ $key === 'total_hours' ? 'formatHours(data.cards.total_hours)' : "data.cards.{$key}.toLocaleString()" }} : '—'">—</div>
                    </div>
                @endforeach
            </section>

            {{-- Charts --}}
            <section class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-5">
                    <h3 class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ __('Hours per area') }}</h3>
                    <p x-show="data && data.charts.by_area.length === 0" x-cloak class="mt-4 text-sm text-gray-500 dark:text-gray-400">{{ __('No rows match the filters') }}</p>
                    <div x-show="data && data.charts.by_area.length > 0" class="relative mt-3" style="height: 160px">
                        <canvas x-ref="areaChart" aria-label="{{ __('Hours per area chart') }}" role="img"></canvas>
                    </div>
                </div>
                <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-5">
                    <h3 class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ __('Hours per resource') }}</h3>
                    <p x-show="data && data.charts.by_resource.length === 0" x-cloak class="mt-4 text-sm text-gray-500 dark:text-gray-400">{{ __('No rows match the filters') }}</p>
                    <div x-show="data && data.charts.by_resource.length > 0" class="relative mt-3" style="height: 160px">
                        <canvas x-ref="resourceChart" aria-label="{{ __('Hours per resource chart') }}" role="img"></canvas>
                    </div>
                </div>
            </section>

            {{-- Summary per resource --}}
            <section class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-5 overflow-x-auto">
                <h3 class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ __('Total hours per resource') }}</h3>
                <table class="mt-3 min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                            <th class="py-2 pe-4 font-medium">ResourceName</th>
                            <th class="py-2 font-medium text-right">{{ __('Hours') }}</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-900 dark:text-gray-100">
                        <template x-for="row in data?.summary ?? []" :key="row.resource_name">
                            <tr class="border-b border-gray-100 dark:border-gray-700">
                                <td class="py-1.5 pe-4" x-text="row.resource_name"></td>
                                <td class="py-1.5 text-right tabular-nums" x-text="formatHours(row.hours)"></td>
                            </tr>
                        </template>
                        <tr x-show="data && data.summary.length === 0" x-cloak>
                            <td colspan="2" class="py-3 text-gray-500 dark:text-gray-400">{{ __('No rows match the filters') }}</td>
                        </tr>
                    </tbody>
                    <tfoot x-show="data && data.summary.length > 0">
                        <tr class="font-semibold text-gray-900 dark:text-gray-100">
                            <td class="pt-2 pe-4">{{ __('Total') }}</td>
                            <td class="pt-2 text-right tabular-nums" x-text="data ? formatHours(data.total_hours) : ''"></td>
                        </tr>
                    </tfoot>
                </table>
            </section>

            {{-- Rows table --}}
            <section class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-5">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <h3 class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ __('Timesheet rows') }}</h3>
                    <div class="flex items-center gap-3">
                        <input type="search" x-model.debounce.300ms="filters.search" placeholder="{{ __('Search…') }}"
                               aria-label="{{ __('Search rows') }}" class="{{ $inputClasses }} sm:w-64">
                        <select x-model.number="perPage" aria-label="{{ __('Rows per page') }}"
                                class="rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 text-sm shadow-sm">
                            @foreach ($perPageOptions as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mt-3 overflow-x-auto" :class="loading && 'opacity-60 transition-opacity'">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                @foreach ($columns as $key => $label)
                                    <th class="py-2 pe-4 font-medium whitespace-nowrap {{ $key === 'hours' ? 'text-right' : '' }}">
                                        <button type="button" class="inline-flex items-center gap-1 hover:text-gray-900 dark:hover:text-gray-100" @click="sortBy('{{ $key }}')">
                                            {{ $label }} <span class="text-[10px]" x-text="sortIndicator('{{ $key }}')"></span>
                                        </button>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="text-gray-900 dark:text-gray-100">
                            <template x-for="(row, index) in data?.rows.data ?? []" :key="index">
                                <tr class="border-b border-gray-100 dark:border-gray-700 align-top">
                                    <td class="py-1.5 pe-4 whitespace-nowrap tabular-nums" x-text="row.work_date"></td>
                                    <td class="py-1.5 pe-4 whitespace-nowrap" x-text="row.resource_name"></td>
                                    <td class="py-1.5 pe-4 tabular-nums" x-text="row.vsts_id"></td>
                                    <td class="py-1.5 pe-4 min-w-48" x-text="row.task_name"></td>
                                    <td class="py-1.5 pe-4" x-text="row.project_name"></td>
                                    <td class="py-1.5 pe-4" x-text="row.area_name"></td>
                                    <td class="py-1.5 pe-4" x-text="row.iteration_name ?? '—'"></td>
                                    <td class="py-1.5 pe-4 text-right tabular-nums" x-text="formatHours(row.hours)"></td>
                                    <td class="py-1.5" x-text="row.status"></td>
                                </tr>
                            </template>
                            <tr x-show="data && data.rows.data.length === 0" x-cloak>
                                <td colspan="9" class="py-3 text-gray-500 dark:text-gray-400">{{ __('No rows match the filters') }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="font-semibold text-gray-900 dark:text-gray-100">
                                <td colspan="7" class="pt-2 pe-4">{{ __('Total (all filtered rows)') }}</td>
                                <td class="pt-2 pe-4 text-right tabular-nums" x-text="data ? formatHours(data.total_hours) : ''"></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="mt-4 flex items-center justify-between text-sm text-gray-600 dark:text-gray-400">
                    <span x-text="rangeLabel"></span>
                    <div class="flex items-center gap-2">
                        <x-secondary-button type="button" @click="goToPage(page - 1)" x-bind:disabled="page <= 1">{{ __('Previous') }}</x-secondary-button>
                        <span class="tabular-nums" x-text="data ? `${data.rows.meta.current_page} / ${data.rows.meta.last_page}` : ''"></span>
                        <x-secondary-button type="button" @click="goToPage(page + 1)" x-bind:disabled="!data || page >= data.rows.meta.last_page">{{ __('Next') }}</x-secondary-button>
                    </div>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
