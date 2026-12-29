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
        ])->get();

        $projectSlug = Str::slug($fieldReport->project->name) ?: 'proyecto';
        $reportSlug = Str::slug($fieldReport->name) ?: 'reporte';
        $filename = $projectSlug.'-'.$reportSlug.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($records, $fieldReport, $reportService): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_merge([
                'Fecha de captura',
                'Fecha de sincronización',
                'Trabajador',
                'Cédula',
                'Dispositivo',
                'Usuario histórico',
                'Versión de app',
                'Versión del formulario',
                'Latitud y longitud',
                'Por revisar',
            ], $fieldReport->columns->pluck('label')->all()), ';');

            foreach ($records as $record) {
                $row = $reportService->formatRecord($record, $fieldReport);

                fputcsv($out, array_merge([
                    $row['captured_at'],
                    $row['synced_at'],
                    $row['worker_name'],
                    $row['worker_document'],
                    $row['device'],
                    $row['historical_user'],
                    $row['app_version'],
                    'v'.$row['version'],
                    $row['gps'],
                    $row['needs_review'] ? 'Sí' : 'No',
                ], $row['columns']), ';');
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
