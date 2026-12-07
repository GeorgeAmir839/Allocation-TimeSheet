<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUploadRequest;
use App\Models\Upload;
use App\Services\TimesheetImportService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class UploadController extends Controller
{
    public function index(): View
    {
        return view('uploads.index', [
            'uploads' => Upload::query()->with('user')->latest()->latest('id')->paginate(20),
        ]);
    }

    public function store(StoreUploadRequest $request, TimesheetImportService $importer): RedirectResponse
    {
        $file = $request->file('file');
        $path = $file->storeAs('uploads', Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), 'local');

        $upload = Upload::create([
            'user_id' => $request->user()->id,
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $path,
            'status' => Upload::STATUS_PROCESSING,
        ]);

        try {
            $importer->import($upload);
        } catch (LockTimeoutException) {
            Storage::disk('local')->delete($path);
            $upload->delete();

            return back()->withErrors(['file' => 'Another upload is being processed, try again in a moment.']);
        }

        return redirect()->route('uploads.show', $upload);
    }

    public function show(Upload $upload): View
    {
        return view('uploads.show', [
            'upload' => $upload->load('user'),
            'rejectedRows' => $upload->rejectedRows()->orderBy('row_number')->paginate(50),
        ]);
    }
}
