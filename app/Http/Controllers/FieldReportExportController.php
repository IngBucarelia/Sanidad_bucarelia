<?php

namespace App\Http\Controllers;

use App\Models\FieldReport;
use App\Services\FieldReportService;
use App\Services\ProjectRecordQueryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FieldReportExportController extends Controller
{
    public function __invoke(
        Request $request,
        FieldReport $fieldReport,
        ProjectRecordQueryService $recordService,
        FieldReportService $reportService,
    ): StreamedResponse {
        $fieldReport->load(['project', 'columns']);
        Gate::forUser($request->user())->authorize('view', $fieldReport);
        Gate::forUser($request->user())->authorize('exportRecords', $fieldReport->project);

        $records = $recordService->buildQuery($fieldReport->project, [
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
            'collector_id' => (string) $request->query('collector_id', ''),
            'worker_document' => (string) $request->query('worker_document', ''),
            'device_id' => (string) $request->query('device_id', ''),
            'choice_screen_id' => (string) $request->query('choice_screen_id', ''),
            'choice_option_key' => (string) $request->query('choice_option_key', ''),
        ])->get();
        $rows = $reportService->formatRecords($records, $fieldReport);
        $rawColumnFilters = $request->query('column_filters', []);
        $columnFilters = [];

        if (is_array($rawColumnFilters)) {
            foreach ($rawColumnFilters as $columnId => $value) {
                if (is_scalar($value)) {
                    $columnFilters[(string) $columnId] = (string) $value;
                }
            }
        }

        $rows = $reportService->filterRows($rows, $fieldReport, $columnFilters);

        $projectSlug = Str::slug($fieldReport->project->name) ?: 'proyecto';
        $reportSlug = Str::slug($fieldReport->name) ?: 'reporte';
        $filename = $projectSlug.'-'.$reportSlug.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows, $fieldReport): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, $fieldReport->columns->pluck('label')->all(), ';');

            foreach ($rows as $row) {
                fputcsv($out, $row['columns'], ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
