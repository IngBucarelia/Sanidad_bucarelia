<?php

namespace App\Services;

use App\Models\FieldReport;
use App\Models\FormScreen;
use App\Models\Project;
use App\Models\Record;

class FieldReportService
{
    /**
     * @var array<string, array{label: string, description: string}>
     */
    public const RECORD_SOURCES = [
        'record:captured_at' => [
            'label' => 'Fecha de captura',
            'description' => 'Fecha y hora en que se capturó el registro.',
        ],
        'record:synced_at' => [
            'label' => 'Fecha de sincronización',
            'description' => 'Fecha y hora en que llegó el registro al sistema.',
        ],
        'record:worker_name' => [
            'label' => 'Trabajador',
            'description' => 'Nombre confirmado del trabajador.',
        ],
        'record:worker_document' => [
            'label' => 'Cédula del trabajador',
            'description' => 'Documento del trabajador asociado al registro.',
        ],
        'record:device' => [
            'label' => 'Dispositivo',
            'description' => 'Celular que envió el registro.',
        ],
        'record:historical_user' => [
            'label' => 'Usuario histórico',
            'description' => 'Usuario asociado al registro, cuando existe.',
        ],
        'record:app_version' => [
            'label' => 'Versión de la app',
            'description' => 'Versión de la aplicación usada en el celular.',
        ],
        'record:form_version' => [
            'label' => 'Versión del formulario',
            'description' => 'Versión publicada que se usó al capturar.',
        ],
        'record:coordinates' => [
            'label' => 'Coordenadas',
            'description' => 'Latitud y longitud capturadas.',
        ],
        'record:gps_accuracy' => [
            'label' => 'Precisión GPS',
            'description' => 'Precisión reportada por el dispositivo en metros.',
        ],
        'record:gps_status' => [
            'label' => 'Estado GPS',
            'description' => 'Estado de la ubicación capturada.',
        ],
        'record:needs_review' => [
            'label' => 'Revisión',
            'description' => 'Indica si el registro necesita revisión.',
        ],
    ];

    public function __construct(private readonly ProjectRecordQueryService $recordService) {}

    /**
     * @return array<string, array{id: int, title: string, type: string, type_label: string, versions: list<int>, is_current: bool, sort_order: int}>
     */
    public function screensForProject(Project $project): array
    {
        $screens = [];

        foreach ($project->versions()->reorder()->orderBy('number')->get() as $version) {
            $rawScreens = is_array($version->definition['screens'] ?? null)
                ? $version->definition['screens']
                : [];

            foreach ($rawScreens as $index => $rawScreen) {
                $this->mergeScreen(
                    $screens,
                    [
                        'id' => (int) ($rawScreen['id'] ?? 0),
                        'title' => (string) ($rawScreen['title'] ?? ''),
                        'type' => (string) ($rawScreen['type'] ?? ''),
                    ],
                    $index,
                    (int) $version->number,
                    false,
                );
            }
        }

        $form = $project->form()->with(['screens' => fn ($query) => $query
            ->whereNotIn('type', [
                FormScreen::TYPE_START,
                FormScreen::TYPE_WORKER_DOCUMENT,
                FormScreen::TYPE_PHOTO,
                FormScreen::TYPE_SAVE,
            ])
            ->orderBy('sort_order')
            ->orderBy('id')])->first();

        foreach ($form?->screens ?? [] as $screen) {
            $this->mergeScreen(
                $screens,
                [
                    'id' => (int) $screen->id,
                    'title' => $screen->title,
                    'type' => $screen->type,
                ],
                (int) $screen->sort_order,
                null,
                true,
            );
        }

        uasort($screens, fn (array $a, array $b): int => ($a['sort_order'] <=> $b['sort_order'])
            ?: strnatcasecmp($a['title'], $b['title'])
            ?: ($a['id'] <=> $b['id']));

        return $screens;
    }

    /**
     * @return array{id: int, columns: list<string>}
     */
    public function formatRecord(Record $record, FieldReport $report): array
    {
        $valuesBySource = [
            'record:captured_at' => $record->captured_at?->format('d/m/Y H:i') ?? '',
            'record:synced_at' => $record->synced_at?->format('d/m/Y H:i') ?? '',
            'record:worker_name' => $record->worker_name ?? '',
            'record:worker_document' => $record->worker_document ?? '',
            'record:device' => $record->device?->name ?? '',
            'record:historical_user' => $record->user?->name ?? '',
            'record:app_version' => $record->app_version ?? '',
            'record:form_version' => 'v'.(int) $record->version_number,
            'record:coordinates' => $this->formatCoordinates($record),
            'record:gps_accuracy' => $record->gps_accuracy !== null ? '±'.(int) $record->gps_accuracy.' m' : '',
            'record:gps_status' => match ($record->gps_flag) {
                'ok' => 'OK',
                'low_accuracy' => 'Precisión baja',
                default => 'Sin GPS',
            },
            'record:needs_review' => $record->needs_review ? 'Sí' : 'No',
        ];

        foreach ($this->recordService->formatReadableAnswers($record) as $answer) {
            $valuesBySource[(string) $answer['screen_id']] = $answer['value'];
        }

        $columnValues = [];

        foreach ($report->columns as $column) {
            $values = [];

            foreach ($column->screen_ids as $sourceKey) {
                $value = $valuesBySource[(string) $sourceKey] ?? '';

                if ($value !== '' && $value !== '—' && ! in_array($value, $values, true)) {
                    $values[] = $value;
                }
            }

            $columnValues[] = implode(' / ', $values);
        }

        return [
            'id' => (int) $record->id,
            'columns' => $columnValues,
        ];
    }

    /**
     * @param  array<string, array{id: int, title: string, type: string, type_label: string, versions: list<int>, is_current: bool, sort_order: int}>  $screens
     * @param  array{id: int, title: string, type: string}  $rawScreen
     */
    private function mergeScreen(
        array &$screens,
        array $rawScreen,
        int $sortOrder,
        ?int $version,
        bool $isCurrent,
    ): void {
        $screenId = $rawScreen['id'];

        if ($screenId <= 0 || in_array($rawScreen['type'], [
            FormScreen::TYPE_START,
            FormScreen::TYPE_WORKER_DOCUMENT,
            FormScreen::TYPE_PHOTO,
            FormScreen::TYPE_SAVE,
        ], true)) {
            return;
        }

        $key = (string) $screenId;
        $title = trim($rawScreen['title']) !== ''
            ? trim($rawScreen['title'])
            : "Pantalla #{$screenId}";

        if (! isset($screens[$key])) {
            $screens[$key] = [
                'id' => $screenId,
                'title' => $title,
                'type' => $rawScreen['type'],
                'type_label' => FormScreen::TYPE_OPTIONS[$rawScreen['type']] ?? 'Control',
                'versions' => [],
                'is_current' => false,
                'sort_order' => $sortOrder,
            ];
        }

        if ($isCurrent) {
            $screens[$key]['title'] = $title;
            $screens[$key]['type'] = $rawScreen['type'];
            $screens[$key]['type_label'] = FormScreen::TYPE_OPTIONS[$rawScreen['type']] ?? 'Control';
            $screens[$key]['is_current'] = true;
            $screens[$key]['sort_order'] = $sortOrder;
        }

        if ($version !== null && ! in_array($version, $screens[$key]['versions'], true)) {
            $screens[$key]['versions'][] = $version;
            sort($screens[$key]['versions']);
        }
    }

    private function formatCoordinates(Record $record): string
    {
        if ($record->gps_latitude === null || $record->gps_longitude === null) {
            return '';
        }

        return number_format((float) $record->gps_latitude, 7, '.', '')
            .', '
            .number_format((float) $record->gps_longitude, 7, '.', '');
    }
}
