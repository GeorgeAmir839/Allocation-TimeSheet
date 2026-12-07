<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight truncate">
                {{ $upload->original_name }}
            </h2>
            <a href="{{ route('uploads.index') }}" class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline whitespace-nowrap">← {{ __('All uploads') }}</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                <div class="flex flex-wrap items-center gap-3 text-sm text-gray-600 dark:text-gray-400">
                    <x-upload-status :status="$upload->status" />
                    <span>{{ __('Uploaded :date by :name', ['date' => $upload->created_at->format('Y-m-d H:i'), 'name' => $upload->user->name]) }}</span>
                    @if ($upload->date_from)
                        <span>· {{ __('Dates covered: :from → :to', ['from' => $upload->date_from->format('Y-m-d'), 'to' => $upload->date_to->format('Y-m-d')]) }}</span>
                    @endif
                </div>

                @if ($upload->error_message)
                    <div class="mt-4 rounded-md bg-red-50 dark:bg-red-900/30 p-4 text-sm text-red-800 dark:text-red-300">
                        {{ $upload->error_message }}
                    </div>
                @endif

                <dl class="mt-6 grid grid-cols-2 sm:grid-cols-4 gap-4">
                    @foreach ([__('Rows read') => $upload->rows_read, __('Imported') => $upload->rows_imported, __('Rejected') => $upload->rows_rejected, __('Earlier rows replaced') => $upload->rows_replaced] as $label => $value)
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-4">
                            <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                            <dd class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100 tabular-nums">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            @if ($rejectedRows->total() > 0)
                <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6 overflow-x-auto">
                    <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ __('Rejected rows') }}</h3>

                    <table class="mt-4 min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 pe-4 font-medium">{{ __('Row') }}</th>
                                <th class="py-2 pe-4 font-medium">{{ __('Reasons') }}</th>
                                <th class="py-2 font-medium">{{ __('Values') }}</th>
                            </tr>
                        </thead>
                        <tbody class="text-gray-900 dark:text-gray-100 align-top">
                            @foreach ($rejectedRows as $row)
                                <tr class="border-b border-gray-100 dark:border-gray-700">
                                    <td class="py-2 pe-4 tabular-nums">{{ $row->row_number }}</td>
                                    <td class="py-2 pe-4">
                                        <ul class="list-disc ps-4 text-red-700 dark:text-red-400">
                                            @foreach ($row->reasons as $reason)
                                                <li>{{ $reason }}</li>
                                            @endforeach
                                        </ul>
                                    </td>
                                    <td class="py-2 text-xs text-gray-600 dark:text-gray-400">
                                        @foreach ($row->values as $column => $value)
                                            <span class="me-3"><span class="font-medium">{{ $column }}:</span> {{ $value === null || $value === '' ? '—' : $value }}</span>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    <div class="mt-4">{{ $rejectedRows->links() }}</div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
