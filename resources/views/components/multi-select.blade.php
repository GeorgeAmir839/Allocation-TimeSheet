@props(['label', 'options', 'model', 'placeholder' => __('All')])

{{--
    Searchable multi-select bound to a parent Alpine property via x-model.
    $options: list of strings, or list of ['value' => ..., 'label' => ...].
--}}
<div x-data="multiSelect(@js($options))" x-modelable="selected" x-model="{{ $model }}"
     class="relative" @click.outside="open = false" @keydown.escape.window="open = false">
    <span class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">{{ $label }}</span>

    <button type="button" @click="open = !open"
            class="w-full flex items-center justify-between gap-2 rounded-md border border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-left text-sm text-gray-900 dark:text-gray-100 shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
        <span class="truncate" x-text="summary(@js($placeholder))"></span>
        <svg class="h-4 w-4 shrink-0 text-gray-400" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.17l3.71-3.94a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
    </button>

    <div x-show="open" x-cloak x-transition.opacity
         class="absolute z-30 mt-1 w-full min-w-64 rounded-md border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-lg">
        <div class="p-2 border-b border-gray-100 dark:border-gray-700">
            <input type="search" x-model="query" x-ref="search" placeholder="{{ __('Type to search…') }}"
                   class="w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 text-sm py-1.5">
        </div>

        <ul class="max-h-64 overflow-y-auto py-1 text-sm">
            <template x-for="option in visibleOptions()" :key="option.value">
                <li>
                    <label class="flex items-start gap-2 px-3 py-1.5 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-800 dark:text-gray-200">
                        <input type="checkbox" class="mt-0.5 rounded border-gray-300 dark:border-gray-600 text-indigo-600"
                               :checked="isSelected(option.value)" @change="toggle(option.value)">
                        <span class="break-all" x-text="option.label"></span>
                    </label>
                </li>
            </template>
            <li x-show="visibleOptions().length === 0" class="px-3 py-2 text-gray-500 dark:text-gray-400">{{ __('No matches') }}</li>
            <li x-show="hiddenCount() > 0" class="px-3 py-2 text-xs text-gray-500 dark:text-gray-400"
                x-text="`${hiddenCount()} {{ __('more — type to narrow the list') }}`"></li>
        </ul>

        <div class="flex justify-between border-t border-gray-100 dark:border-gray-700 px-3 py-2 text-xs">
            <span class="text-gray-500 dark:text-gray-400" x-text="`${selected.length} {{ __('selected') }}`"></span>
            <button type="button" class="text-indigo-600 dark:text-indigo-400 hover:underline" @click="selected = []">{{ __('Clear') }}</button>
        </div>
    </div>
</div>
