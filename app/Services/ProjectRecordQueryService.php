<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\Record;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ProjectRecordQueryService
{
    /**
     * Build a filtered Eloquent query for a project's records.
     *
     * @param  array{date_from?: string, date_to?: string, collector_id?: string|int|null, worker_document?: string|null, device_id?: string|int|null, choice_screen_id?: string|int|null, choice_option_key?: string|null}  $filters
     */
    public function buildQuery(Project $project, array $filters = []): Builder
    {
        $query = Record::query()
            ->where('project_id', $project->id)
            ->with(['user', 'device', 'projectVersion'])
            ->withCount('photos');

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '') {
            try {
                $start = Carbon::parse($dateFrom)->startOfDay();
                $query->where('captured_at', '>=', $start);
            } catch (\Throwable) {
                // Ignore invalid date filter
            }
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '') {
            try {
                $end = Carbon::parse($dateTo)->endOfDay();
                $query->where('captured_at', '<=', $end);
            } catch (\Throwable) {
                // Ignore invalid date filter
            }
        }

        $collectorId = $filters['collector_id'] ?? null;
        if ($collectorId !== null && $collectorId !== '' && is_numeric($collectorId)) {
            $query->where('user_id', (int) $collectorId);
        }

        $workerDocument = trim((string) ($filters['worker_document'] ?? ''));
        if ($workerDocument !== '') {
            $query->where('worker_document', $workerDocument);
        }

        $deviceId = $filters['device_id'] ?? null;
        if ($deviceId !== null && $deviceId !== '' && is_numeric($deviceId)) {
            $query->where('project_device_id', (int) $deviceId);
        }

        $choiceScreenId = trim((string) ($filters['choice_screen_id'] ?? ''));
        $choiceOptionKey = trim((string) ($filters['choice_option_key'] ?? ''));

        if ($choiceScreenId !== '' && $choiceOptionKey !== '' && is_numeric($choiceScreenId)) {
            $screenKey = (string) ((int) $choiceScreenId);
            $query->where(function (Builder $q) use ($screenKey, $choiceOptionKey): void {
                $q->where("answers->{$screenKey}", $choiceOptionKey)
                    ->orWhereJsonContains("answers->{$screenKey}", $choiceOptionKey)
                    ->orWhere("answers->{$screenKey}->option", $choiceOptionKey);
            });
        }

        return $query->orderByDesc('captured_at')->orderByDesc('id');
    }

    /**
     * Collect all choice screens across the project's published versions
     * so users can filter by selection answers even across versions.
     *
     * @return array<int, array{id: string, title: string, type: string, options: array<string, string>}>
     */
    public function getChoiceScreensForProject(Project $project): array
    {
        $versions = $project->versions()->orderBy('number')->get();
        $screens = [];

        foreach ($versions as $version) {
            $rawScreens = is_array($version->definition['screens'] ?? null)
                ? $version->definition['screens']
                : [];

            foreach ($rawScreens as $raw) {
                $type = (string) ($raw['type'] ?? '');
                if (! in_array($type, [
                    'single_choice',
                    'single_choice_with_number',
                    'multiple_choice',
                ], true)) {
                    continue;
                }

                $id = (string) ((int) ($raw['id'] ?? 0));
                if ($id === '0') {
                    continue;
                }

                $title = trim((string) ($raw['title'] ?? '')) !== ''
                    ? trim((string) $raw['title'])
                    : "Pregunta #{$id}";

                if (! isset($screens[$id])) {
                    $screens[$id] = [
                        'id' => $id,
                        'title' => $title,
                        'type' => $type,
                        'options' => [],
                    ];
                } else {
                    $screens[$id]['title'] = $title;
                }

                foreach (is_array($raw['options'] ?? null) ? $raw['options'] : [] as $option) {
                    $key = (string) ($option['key'] ?? '');
                    if ($key !== '') {
                        $screens[$id]['options'][$key] = (string) ($option['label'] ?? $key);
                    }
                }
            }
        }

        return $screens;
    }

    /**
     * Build a map of screen metadata for a specific ProjectVersion.
     *
     * @return array<string, array{id: string, title: string, type: string, options: array<string, string>}>
     */
    public function getScreensMap(?ProjectVersion $version): array
    {
        $map = [];
        if ($version === null) {
            return $map;
        }

        $rawScreens = is_array($version->definition['screens'] ?? null)
            ? $version->definition['screens']
            : [];

        foreach ($rawScreens as $raw) {
            $id = (string) ((int) ($raw['id'] ?? 0));
            if ($id === '0') {
                continue;
            }

            $options = [];
            foreach (is_array($raw['options'] ?? null) ? $raw['options'] : [] as $option) {
                $key = (string) ($option['key'] ?? '');
                if ($key !== '') {
                    $options[$key] = (string) ($option['label'] ?? $key);
                }
            }

            $map[$id] = [
                'id' => $id,
                'title' => trim((string) ($raw['title'] ?? '')) !== '' ? trim((string) $raw['title']) : "Pantalla #{$id}",
                'type' => (string) ($raw['type'] ?? ''),
                'options' => $options,
            ];
        }

        return $map;
    }

    /**
     * Format a single record's answers into readable label => value rows using its EXACT captured version.
     *
     * @return list<array{screen_id: string, label: string, value: string}>
     */
    public function formatReadableAnswers(Record $record): array
    {
        $screensMap = $this->getScreensMap($record->projectVersion);
        $answers = is_array($record->answers) ? $record->answers : [];
        $rows = [];

        foreach ($answers as $rawScreenId => $rawValue) {
            $screenId = (string) $rawScreenId;
            $screen = $screensMap[$screenId] ?? null;

            if ($screen !== null && in_array($screen['type'], ['start', 'worker_document', 'photo'], true)) {
                continue;
            }

            $label = $screen['title'] ?? "Pantalla #{$screenId}";
            $options = $screen['options'] ?? [];

            if (($screen['type'] ?? '') === 'list_with_quantities') {
                $value = $this->formatQuantityAnswer($rawValue, $options);
            } elseif (($screen['type'] ?? '') === 'single_choice_with_number') {
                $value = $this->formatChoiceWithNumberAnswer($rawValue, $options);
            } elseif (is_array($rawValue)) {
                $value = implode(', ', array_map(
                    fn ($item): string => $options[(string) $item] ?? (string) $item,
                    $rawValue
                ));
            } elseif ($rawValue === null || $rawValue === '') {
                $value = '—';
            } else {
                $value = $options[(string) $rawValue] ?? (string) $rawValue;
            }

            $rows[] = [
                'screen_id' => $screenId,
                'label' => $label,
                'value' => $value,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $options
     */
    private function formatChoiceWithNumberAnswer(mixed $rawValue, array $options): string
    {
        if (! is_array($rawValue)) {
            return '—';
        }

        $optionKey = trim((string) ($rawValue['option'] ?? ''));
        $number = $rawValue['value'] ?? null;

        if ($optionKey === '' || $number === null || trim((string) $number) === '') {
            return '—';
        }

        return ($options[$optionKey] ?? $optionKey).': '.(string) $number;
    }

    /**
     * @param  array<string, string>  $options
     */
    private function formatQuantityAnswer(mixed $rawValue, array $options): string
    {
        if (! is_array($rawValue)) {
            return '—';
        }

        $parts = [];
        $seen = [];

        foreach ($options as $key => $label) {
            $key = (string) $key;

            if (array_key_exists($key, $rawValue)) {
                $seen[$key] = true;
                $quantity = $this->normalizeQuantity($rawValue[$key]);

                if ($quantity !== null && $quantity > 0) {
                    $parts[] = $label.': '.$quantity;
                }
            }
        }

        foreach ($rawValue as $key => $rawQuantity) {
            $key = (string) $key;

            if (isset($seen[$key])) {
                continue;
            }

            $quantity = $this->normalizeQuantity($rawQuantity);

            if ($quantity !== null && $quantity > 0) {
                $parts[] = $key.': '.$quantity;
            }
        }

        return $parts !== [] ? implode(', ', $parts) : '—';
    }

    private function normalizeQuantity(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (is_float($value)) {
            return is_finite($value) && $value >= 0 && floor($value) === $value ? (int) $value : null;
        }

        if (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return null;
    }

    /**
     * Collect ordered list of all non-start, non-photo question columns across a collection of records.
     *
     * @param  Collection<int, Record>  $records
     * @return array<string, string>  screen_id => title
     */
    public function collectExportColumns(Collection $records): array
    {
        $columns = [];

        foreach ($records as $record) {
            foreach ($this->formatReadableAnswers($record) as $row) {
                $columns[$row['screen_id']] = $row['label'];
            }
        }

        return $columns;
    }
}
