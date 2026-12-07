<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Uploads') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg p-6">
                <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ __('Upload a timesheet') }}</h3>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    {{ __('Excel (.xlsx, .xls) or CSV, up to 10 MB. The "TimeSheet" sheet is read (or the first sheet if there is none). Rows already stored for the dates in the file are replaced.') }}
                </p>

                <form method="POST" action="{{ route('uploads.store') }}" enctype="multipart/form-data" class="mt-4 flex flex-col sm:flex-row sm:items-center gap-4">
                    @csrf
                    <input type="file" name="file" accept=".xlsx,.xls,.csv" required
                           class="block w-full text-sm text-gray-700 dark:text-gray-300 file:me-4 file:rounded-md file:border-0 file:bg-gray-100 dark:file:bg-gray-700 file:px-4 file:py-2 file:text-sm file:font-medium">
                    <x-primary-button>{{ __('Upload') }}</x-primary-button>
                </form>
                <x-input-error :messages="$errors->get('file')" class="mt-2" />
            </div>

            <div class="bg-white dark:bg-gray-800 shadow-sm sm:rounded-lg">
                <div class="p-6 pb-0">
                    <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">{{ __('Upload history') }}</h3>
                </div>

                <div class="p-6 overflow-x-auto">
                    @if ($uploads->isEmpty())
                        <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('No uploads yet.') }}</p>
                    @else
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                    <th class="py-2 pe-4 font-medium">{{ __('File') }}</th>
                                    <th class="py-2 pe-4 font-medium">{{ __('Uploaded at') }}</th>
                                    <th class="py-2 pe-4 font-medium">{{ __('Uploaded by') }}</th>
                                    <th class="py-2 pe-4 font-medium text-right">{{ __('Read') }}</th>
                                    <th class="py-2 pe-4 font-medium text-right">{{ __('Imported') }}</th>
                                    <th class="py-2 pe-4 font-medium text-right">{{ __('Rejected') }}</th>
                                    <th class="py-2 pe-4 font-medium text-right">{{ __('Replaced') }}</th>
                                    <th class="py-2 pe-4 font-medium">{{ __('Dates covered') }}</th>
                                    <th class="py-2 font-medium">{{ __('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody class="text-gray-900 dark:text-gray-100">
                                @foreach ($uploads as $upload)
                                    <tr class="border-b border-gray-100 dark:border-gray-700">
                                        <td class="py-2 pe-4">
                                            <a href="{{ route('uploads.show', $upload) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline">{{ $upload->original_name }}</a>
                                        </td>
                                        <td class="py-2 pe-4 whitespace-nowrap">{{ $upload->created_at->format('Y-m-d H:i') }}</td>
                                        <td class="py-2 pe-4">{{ $upload->user->name }}</td>
                                        <td class="py-2 pe-4 text-right tabular-nums">{{ $upload->rows_read }}</td>
                                        <td class="py-2 pe-4 text-right tabular-nums">{{ $upload->rows_imported }}</td>
                                        <td class="py-2 pe-4 text-right tabular-nums">{{ $upload->rows_rejected }}</td>
                                        <td class="py-2 pe-4 text-right tabular-nums">{{ $upload->rows_replaced }}</td>
                                        <td class="py-2 pe-4 whitespace-nowrap">
                                            @if ($upload->date_from)
                                                {{ $upload->date_from->format('Y-m-d') }} → {{ $upload->date_to->format('Y-m-d') }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="py-2"><x-upload-status :status="$upload->status" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        <div class="mt-4">{{ $uploads->links() }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
