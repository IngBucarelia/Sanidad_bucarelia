<?php

namespace App\Actions;

use App\Models\FormScreen;
use App\Models\FormScreenOption;
use App\Models\Project;
use App\Models\ProjectForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportCyberTrackerProject
{
    /**
     * @param  array<string, mixed>  $parsed
     */
    public function execute(array $parsed, User $author, string $projectName, string $description = ''): Project
    {
        return DB::transaction(function () use ($parsed, $author, $projectName, $description): Project {
            $name = trim($projectName) !== ''
                ? Str::limit(trim($projectName), 120, '')
                : 'Proyecto importado de CyberTracker';

            $project = Project::create([
                'name' => $name,
                'description' => trim($description) !== ''
                    ? trim($description)
                    : 'Importado desde CyberTracker Classic (solo estructura).',
                'icon' => 'clipboard',
                'color' => '#1F5C33',
                'status' => Project::STATUS_DRAFT,
                'created_by' => $author->id,
            ]);

            /** @var ProjectForm $form */
            $form = $project->form()->create([]);
            $required = $form->ensureRequiredScreens();
            $start = $required['start'];
            $worker = $required['worker'];

            $rawScreens = array_values(is_array($parsed['screens'] ?? null) ? $parsed['screens'] : []);
            $startGuid = (string) ($parsed['start_screen_guid'] ?? '');
            $sourceRoot = collect($rawScreens)->firstWhere('guid', $startGuid) ?? ($rawScreens[0] ?? null);
            $sourceRootGuid = (string) ($sourceRoot['guid'] ?? '');
            $screensByGuid = [];
            $optionsByGuid = [];
            $order = 2;
            $systemScreens = [];

            foreach ($rawScreens as $raw) {
                $guid = (string) ($raw['guid'] ?? '');
                if ($guid === '') {
                    continue;
                }

                $systemEquivalent = (string) ($raw['system_equivalent'] ?? '');
                if ($systemEquivalent === 'start') {
                    $screen = $start;
                    $systemScreens['start'] = $raw;
                } elseif ($systemEquivalent === 'worker_document') {
                    $screen = $worker;
                    $systemScreens['worker_document'] = $raw;
                } else {
                    $screen = $form->screens()->create($this->screenAttributes($raw, $order++));
                }

                $screensByGuid[$guid] = $screen;

                if ($systemEquivalent !== '') {
                    continue;
                }

                foreach (is_array($raw['options'] ?? null) ? $raw['options'] : [] as $optionIndex => $rawOption) {
                    $option = $screen->options()->create([
                        'label' => $this->cleanTitle((string) ($rawOption['label'] ?? 'Opción')),
                        'source_guid' => filled($rawOption['guid'] ?? null) ? (string) $rawOption['guid'] : null,
                        'source_type' => 'Translate__Links',
                        'sort_order' => $optionIndex,
                    ]);
                    $optionsByGuid[$guid.'|'.(string) ($rawOption['guid'] ?? $optionIndex)] = $option;
                }
            }

            foreach ($rawScreens as $raw) {
                $guid = (string) ($raw['guid'] ?? '');
                $screen = $screensByGuid[$guid] ?? null;
                if (! $screen instanceof FormScreen) {
                    continue;
                }

                $systemEquivalent = (string) ($raw['system_equivalent'] ?? '');
                if ($systemEquivalent === 'start') {
                    $screen->next_screen_id = $worker->id;
                } elseif ($systemEquivalent === 'worker_document') {
                    $target = $this->screenTarget($screensByGuid, (string) ($raw['next_screen_guid'] ?? ''));
                    $screen->next_screen_id = $target?->id;
                } else {
                    $target = $this->screenTarget($screensByGuid, (string) ($raw['next_screen_guid'] ?? ''));
                    $screen->next_screen_id = $target?->id;
                }
                $screen->save();

                if ($systemEquivalent !== '') {
                    continue;
                }

                foreach (is_array($raw['options'] ?? null) ? $raw['options'] : [] as $optionIndex => $rawOption) {
                    $key = $guid.'|'.(string) ($rawOption['guid'] ?? $optionIndex);
                    $option = $optionsByGuid[$key] ?? null;
                    if (! $option instanceof FormScreenOption) {
                        continue;
                    }

                    $target = $this->screenTarget($screensByGuid, (string) ($rawOption['target_screen_guid'] ?? ''));
                    $option->target_screen_id = $target?->id;
                    $option->save();
                }

                foreach (is_array($raw['save_buttons'] ?? null) ? $raw['save_buttons'] : [] as $buttonIndex => $rawButton) {
                    $target = $this->screenTarget($screensByGuid, (string) ($rawButton['target_screen_guid'] ?? ''));
                    $screen->buttons()->create([
                        'label' => $this->cleanTitle((string) ($rawButton['label'] ?? 'Guardar')),
                        'color' => filled($rawButton['color'] ?? null) ? (string) $rawButton['color'] : null,
                        'target_screen_id' => $target?->id,
                        'source_guid' => filled($rawButton['source_guid'] ?? null) ? (string) $rawButton['source_guid'] : null,
                        'source_type' => filled($rawButton['source_type'] ?? null) ? (string) $rawButton['source_type'] : null,
                        'sort_order' => $buttonIndex,
                    ]);
                }
            }

            if (! isset($systemScreens['worker_document'])) {
                $rootTargetGuid = (string) ($systemScreens['start']['next_screen_guid'] ?? '');
                $rootTarget = $this->screenTarget($screensByGuid, $rootTargetGuid);
                $worker->next_screen_id = $rootTarget !== null && $rootTarget->id !== $worker->id
                    ? $rootTarget->id
                    : null;
                $worker->save();
            }

            return $project;
        });
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function screenAttributes(array $raw, int $order): array
    {
        $type = (string) ($raw['type'] ?? FormScreen::TYPE_UNKNOWN);
        if (! array_key_exists($type, FormScreen::TYPE_OPTIONS)) {
            $type = FormScreen::TYPE_UNKNOWN;
        }

        return [
            'type' => $type,
            'source_guid' => filled($raw['guid'] ?? null) ? (string) $raw['guid'] : null,
            'source_type' => filled($raw['source_type'] ?? null) ? (string) $raw['source_type'] : null,
            'source_metadata' => [
                'source_name' => (string) ($raw['source_name'] ?? ($raw['title'] ?? '')),
                'controls' => is_array($raw['source_controls'] ?? null) ? $raw['source_controls'] : [],
                'recognized_controls' => is_array($raw['controls'] ?? null) ? $raw['controls'] : [],
            ],
            'title' => $this->cleanTitle((string) ($raw['title'] ?? 'Pantalla')),
            'help_text' => trim((string) ($raw['help_text'] ?? '')) ?: null,
            'is_required' => false,
            'is_return_point' => false,
            'options_display' => FormScreen::DISPLAY_TEXT_ONLY,
            'catalog_id' => null,
            'min_value' => is_numeric($raw['min_value'] ?? null) ? (float) $raw['min_value'] : null,
            'max_value' => is_numeric($raw['max_value'] ?? null) ? (float) $raw['max_value'] : null,
            'max_photos' => $type === FormScreen::TYPE_PHOTO ? 1 : null,
            'sort_order' => $order,
        ];
    }

    /**
     * @param  array<string, FormScreen>  $screensByGuid
     */
    private function screenTarget(array $screensByGuid, string $guid): ?FormScreen
    {
        return $guid !== '' ? ($screensByGuid[$guid] ?? null) : null;
    }

    private function cleanTitle(string $title): string
    {
        $trimmed = trim($title);

        return $trimmed !== '' ? Str::limit($trimmed, 180, '') : 'Sin título';
    }
}
