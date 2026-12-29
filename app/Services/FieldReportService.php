<?php

namespace App\Services;

use App\Models\FieldReport;
use App\Models\FormScreen;
use App\Models\Project;
use App\Models\Record;

class FieldReportService
{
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
     * @return array{id: int, captured_at: string, synced_at: string, worker_name: string, worker_document: string, device: string, historical_user: string, app_version: string, version: int, needs_review: bool, gps: string, columns: list<string>}
     */
    public function formatRecord(Record $record, FieldReport $report): array
    {
        $answersByScreen = [];

        foreach ($this->recordService->formatReadableAnswers($record) as $answer) {
            $answersByScreen[(string) $answer['screen_id']] = $answer['value'];
        }

        $columnValues = [];

        foreach ($report->columns as $column) {
            $values = [];

            foreach ($column->screen_ids as $screenId) {
                $value = $answersByScreen[(string) $screenId] ?? '';

                if ($value !== '' && $value !== '—' && ! in_array($value, $values, true)) {
                    $values[] = $value;
                }
            }

            $columnValues[] = implode(' / ', $values);
        }

        $coordinates = [];

        if ($record->gps_latitude !== null && $record->gps_longitude !== null) {
            $coordinates[] = number_format((float) $record->gps_latitude, 7, '.', '');
            $coordinates[] = number_format((float) $record->gps_longitude, 7, '.', '');
        }

        return [
            'id' => (int) $record->id,
            'captured_at' => $record->captured_at?->format('d/m/Y H:i') ?? '—',
            'synced_at' => $record->synced_at?->format('d/m/Y H:i') ?? '—',
            'worker_name' => $record->worker_name ?: '—',
            'worker_document' => $record->worker_document ?: '—',
            'device' => $record->device?->name ?? '—',
            'historical_user' => $record->user?->name ?? '—',
            'app_version' => $record->app_version ?: '—',
            'version' => (int) $record->version_number,
            'needs_review' => (bool) $record->needs_review,
            'gps' => implode(', ', $coordinates) ?: '—',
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
}
