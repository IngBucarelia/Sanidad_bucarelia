<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Record;
use App\Models\RecordPhoto;
use App\Services\ProjectRecordQueryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectRecordExportController extends Controller
{
    public function export(
        Request $request,
        Project $project,
        string $format,
        ProjectRecordQueryService $service
    ): Response {
        Gate::forUser($request->user())->authorize('exportRecords', $project);

        $format = Str::lower($format);
        abort_unless(in_array($format, ['csv', 'geojson', 'kml'], true), 404);

        $filters = [
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
            'collector_id' => (string) $request->query('collector_id', ''),
            'worker_document' => (string) $request->query('worker_document', ''),
            'device_id' => (string) $request->query('device_id', ''),
            'choice_screen_id' => (string) $request->query('choice_screen_id', ''),
            'choice_option_key' => (string) $request->query('choice_option_key', ''),
        ];

        $records = $service->buildQuery($project, $filters)->get();
        $slug = Str::slug($project->name) ?: 'proyecto';
        $timestamp = now()->format('Ymd-His');

        return match ($format) {
            'csv' => $this->streamCsv($records, $service, "{$slug}-{$timestamp}.csv"),
            'geojson' => $this->downloadGeoJson($records, $project, $service, "{$slug}-{$timestamp}.geojson"),
            'kml' => $this->downloadKml($records, $project, $service, "{$slug}-{$timestamp}.kml"),
        };
    }

    public function photo(Request $request, Project $project, Record $record, RecordPhoto $photo): StreamedResponse
    {
        abort_unless((int) $record->project_id === (int) $project->id, 404);
        abort_unless((int) $photo->record_id === (int) $record->id, 404);

        Gate::forUser($request->user())->authorize('viewPhoto', $record);

        abort_unless(Storage::disk('local')->exists($photo->path), 404);

        return Storage::disk('local')->response($photo->path, null, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function streamCsv($records, ProjectRecordQueryService $service, string $filename): StreamedResponse
    {
        $answerColumns = $service->collectExportColumns($records);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
        ];

        return response()->streamDownload(function () use ($records, $service, $answerColumns): void {
            $out = fopen('php://output', 'w');

            // UTF-8 BOM so Microsoft Excel in Spanish opens accents & ñ properly.
            fwrite($out, "\xEF\xBB\xBF");

            $headerRow = array_merge([
                'UUID',
                'Fecha de captura',
                'Fecha de sincronización',
                'Recolector',
                'Correo',
                'Trabajador',
                'Cédula',
                'Dispositivo',
                'Versión de app',
                'Por revisar',
                'Versión',
                'Latitud',
                'Longitud',
                'Precisión (m)',
                'Estado GPS',
                'Fotos',
            ], array_values($answerColumns));

            // Semicolon separator for Spanish-locale Excel compatibility.
            fputcsv($out, $headerRow, ';');

            foreach ($records as $record) {
                $answersByScreen = [];
                foreach ($service->formatReadableAnswers($record) as $row) {
                    $answersByScreen[$row['screen_id']] = $row['value'];
                }

                $gpsFlagLabel = match ($record->gps_flag) {
                    'ok' => 'OK',
                    'low_accuracy' => 'Precisión baja',
                    default => 'Sin GPS',
                };

                $line = [
                    $record->uuid,
                    $record->captured_at?->format('Y-m-d H:i:s') ?? '',
                    $record->synced_at?->format('Y-m-d H:i:s') ?? '',
                    $record->user?->name ?? '',
                    $record->user?->email ?? '',
                    $record->worker_name ?? '',
                    $record->worker_document ?? '',
                    $record->device?->name ?? '',
                    $record->app_version ?? '',
                    $record->needs_review ? 'Sí' : 'No',
                    'v'.$record->version_number,
                    $record->gps_latitude !== null ? number_format((float) $record->gps_latitude, 7, ',', '') : '',
                    $record->gps_longitude !== null ? number_format((float) $record->gps_longitude, 7, ',', '') : '',
                    $record->gps_accuracy !== null ? (string) $record->gps_accuracy : '',
                    $gpsFlagLabel,
                    (string) ($record->photos_count ?? 0),
                ];

                foreach (array_keys($answerColumns) as $screenId) {
                    $line[] = $answersByScreen[$screenId] ?? '';
                }

                fputcsv($out, $line, ';');
            }

            fclose($out);
        }, $filename, $headers);
    }

    private function downloadGeoJson($records, Project $project, ProjectRecordQueryService $service, string $filename): Response
    {
        $features = [];

        foreach ($records as $record) {
            if ($record->gps_latitude === null || $record->gps_longitude === null) {
                continue;
            }

            $readableAnswers = [];
            foreach ($service->formatReadableAnswers($record) as $row) {
                $readableAnswers[$row['label']] = $row['value'];
            }

            $features[] = [
                'type' => 'Feature',
                'geometry' => [
                    'type' => 'Point',
                    'coordinates' => [(float) $record->gps_longitude, (float) $record->gps_latitude],
                ],
                'properties' => [
                    'uuid' => $record->uuid,
                    'project' => $project->name,
                    'version' => $record->version_number,
                    'collector' => $record->user?->name ?? '',
                    'collector_email' => $record->user?->email ?? '',
                    'worker' => $record->worker_name,
                    'worker_document' => $record->worker_document,
                    'device' => $record->device?->name,
                    'app_version' => $record->app_version,
                    'needs_review' => $record->needs_review,
                    'captured_at' => $record->captured_at?->toISOString(),
                    'synced_at' => $record->synced_at?->toISOString(),
                    'gps_accuracy' => $record->gps_accuracy,
                    'gps_flag' => $record->gps_flag,
                    'photos_count' => (int) ($record->photos_count ?? 0),
                    'answers' => $readableAnswers,
                ],
            ];
        }

        $payload = [
            'type' => 'FeatureCollection',
            'name' => $project->name,
            'features' => $features,
        ];

        return response(
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
            200,
            [
                'Content-Type' => 'application/geo+json; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    private function downloadKml($records, Project $project, ProjectRecordQueryService $service, string $filename): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<kml xmlns="http://www.opengis.net/kml/2.2">'."\n";
        $xml .= '  <Document>'."\n";
        $xml .= '    <name>'.htmlspecialchars($project->name, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</name>'."\n";

        foreach ($records as $record) {
            if ($record->gps_latitude === null || $record->gps_longitude === null) {
                continue;
            }

            $title = trim(($record->worker_name ?: ($record->user?->name ?? 'Registro')).' · '.($record->captured_at?->format('d/m/Y H:i') ?? ''));
            $descriptionParts = [
                '<strong>UUID:</strong> '.e($record->uuid),
                '<strong>Versión:</strong> v'.$record->version_number,
                '<strong>Recolector:</strong> '.e($record->user?->name ?? '—'),
                '<strong>Trabajador:</strong> '.e($record->worker_name ?? '—'),
                '<strong>Cédula:</strong> '.e($record->worker_document ?? '—'),
                '<strong>Dispositivo:</strong> '.e($record->device?->name ?? '—'),
                '<strong>Por revisar:</strong> '.($record->needs_review ? 'Sí' : 'No'),
                '<strong>Precisión GPS:</strong> '.($record->gps_accuracy !== null ? "±{$record->gps_accuracy} m" : '—'),
                '<strong>Fotos:</strong> '.((int) ($record->photos_count ?? 0)),
            ];

            foreach ($service->formatReadableAnswers($record) as $row) {
                $descriptionParts[] = '<strong>'.e($row['label']).':</strong> '.e($row['value']);
            }

            $description = implode('<br/>', $descriptionParts);
            $lng = (float) $record->gps_longitude;
            $lat = (float) $record->gps_latitude;

            $xml .= "    <Placemark>\n";
            $xml .= '      <name>'.htmlspecialchars($title, ENT_XML1 | ENT_QUOTES, 'UTF-8')."</name>\n";
            $xml .= "      <description><![CDATA[{$description}]]></description>\n";
            $xml .= "      <Point><coordinates>{$lng},{$lat},0</coordinates></Point>\n";
            $xml .= "    </Placemark>\n";
        }

        $xml .= "  </Document>\n</kml>\n";

        return response($xml, 200, [
            'Content-Type' => 'application/vnd.google-earth.kml+xml; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
