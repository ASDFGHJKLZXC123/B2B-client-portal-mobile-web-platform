<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateDailyTransactionReport;
use App\Jobs\GenerateMonthlyAccountSummaryReport;
use App\Models\Report;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Report::class);

        return view('admin.reports');
    }

    /**
     * POST /admin/reports
     *
     * Trigger generation of a report. The type and parameters come from the form.
     */
    public function generate(Request $request): RedirectResponse
    {
        $this->authorize('create', Report::class);

        $validated = $request->validate([
            'type'  => ['required', 'in:daily_transactions,monthly_summary'],
            'date'  => ['required_if:type,daily_transactions', 'nullable', 'date'],
            'month' => ['required_if:type,monthly_summary',    'nullable', 'date_format:Y-m'],
        ]);

        $report = Report::create([
            'type'         => $validated['type'],
            'status'       => 'pending',
            'parameters'   => $validated,
            'generated_by' => auth()->id(),
        ]);

        if ($validated['type'] === 'daily_transactions') {
            GenerateDailyTransactionReport::dispatch($report, Carbon::parse($validated['date']));
        } else {
            GenerateMonthlyAccountSummaryReport::dispatch($report, Carbon::parse($validated['month'] . '-01'));
        }

        return back()->with('success', "Report queued. It will be ready shortly.");
    }

    /**
     * GET /admin/reports/{report}/download
     *
     * Stream the CSV to the browser. Admin+manager only.
     */
    public function download(Report $report): StreamedResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorize('download', $report);

        if (! $report->isReady()) {
            return response()->json(['message' => "Report status: {$report->status}"], 409);
        }

        $disk = $report->file_disk ?? 'local';
        $path = $report->file_path;

        if (! Storage::disk($disk)->exists($path)) {
            abort(404, 'Report file not found.');
        }

        $filename = "{$report->type}_{$report->created_at->format('Y-m-d')}.csv";

        return Storage::disk($disk)->download($path, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }
}
