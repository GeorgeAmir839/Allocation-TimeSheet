<?php

namespace App\Http\Controllers;

use App\Exports\TimesheetEntriesExport;
use App\Http\Requests\DashboardFilterRequest;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DashboardController extends Controller
{
    public function __construct(private DashboardService $dashboard) {}

    public function index(DashboardFilterRequest $request): View
    {
        return view('dashboard', [
            'options' => $this->dashboard->filterOptions(),
            'filters' => $request->filters(),
            'perPageOptions' => DashboardFilterRequest::PER_PAGE_OPTIONS,
        ]);
    }

    public function data(DashboardFilterRequest $request): JsonResponse
    {
        return response()->json($this->dashboard->data($request->filters()));
    }

    public function export(DashboardFilterRequest $request): BinaryFileResponse
    {
        return Excel::download(
            new TimesheetEntriesExport($request->filters(), $this->dashboard),
            'timesheet-'.now()->format('Ymd-Hi').'.xlsx',
        );
    }
}
