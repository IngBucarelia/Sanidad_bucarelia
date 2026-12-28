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
     * Create a draft project and its form structure from a parsed CyberTracker payload.
     * Never publishes the project automatically.
     *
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

            $project->members()->attach($author->id, [
                'role' => Project::ROLE_COORDINATOR,
            ]);

            /** @var ProjectForm $form */
            $form = $project->form()->create([]);

            /** @var list<array<string, mixed>> $rawScreens */
            $rawScreens = is_array($parsed['screens'] ?? null) ? $parsed['screens'] : [];
            $screensByGuid = [];
            foreach ($rawScreens as $raw) {
                $guid = (string) ($raw['guid'] ?? '');
                if ($guid !== '') {
                    $screensByGuid[$guid] = $raw;
                }
            }

            $startGuid = (string) ($parsed['start_screen_guid'] ?? '');
            if ($startGuid === '' || ! isset($screensByGuid[$startGuid])) {
                $startGuid = (string) ($rawScreens[0]['guid'] ?? '');
            }

            $visited = [];
            $mainOrder = 0;

            // Ensure first screen in main flow is TYPE_START
            $firstScreen = $screensByGuid[$startGuid] ?? null;
            if ($firstScreen !== null && ($firstScreen['type'] ?? '') === FormScreen::TYPE_START) {
                $visited[$startGuid] = true;
                $form->screens()->create([
                    'type' => FormScreen::TYPE_START,
                    'title' => $this->cleanTitle((string) ($firstScreen['title'] ?? 'Bienvenida')),
                    'help_text' => trim((string) ($firstScreen['help_text'] ?? '')) ?: 'Toca «Comenzar» para iniciar el registro.',
                    'is_required' => false,
                    'is_return_point' => false,
                    'options_display' => FormScreen::DISPLAY_TEXT_ONLY,
                    'sort_order' => $mainOrder++,
                ]);

                $nextGuid = (string) ($firstScreen['next_screen_guid'] ?? '');
                if ($nextGuid !== '' && isset($screensByGuid[$nextGuid])) {
                    $this->importFlow(
                        $form,
                        $screensByGuid,
                        $nextGuid,
                        $visited,
                        null,
                        null,
                        $mainOrder,
                        0
                    );
                }
            } else {
                $form->screens()->create([
                    'type' => FormScreen::TYPE_START,
                    'title' => 'Bienvenida',
                    'help_text' => 'Toca «Comenzar» para iniciar el registro.',
                    'is_required' => false,
                    'is_return_point' => false,
                    'options_display' => FormScreen::DISPLAY_TEXT_ONLY,
                    'sort_order' => $mainOrder++,
                ]);

                if ($startGuid !== '' && isset($screensByGuid[$startGuid])) {
                    $this->importFlow(
                        $form,
                        $screensByGuid,
                        $startGuid,
                        $visited,
                        null,
                        null,
                        $mainOrder,
                        0
                    );
                }
            }

            // Append any unvisited screens to the main flow so no CyberTracker screen is silently dropped.
            foreach ($rawScreens as $raw) {
                $guid = (string) ($raw['guid'] ?? '');
                if ($guid === '' || isset($visited[$guid])) {
                    continue;
                }

                $this->importFlow(
                    $form,
                    $screensByGuid,
                    $guid,
                    $visited,
                    null,
                    null,
                    $mainOrder,
                    0
                );
            }

            return $project;
        });
    }

    /**
     * @param  array<string, array<string, mixed>>  $screensByGuid
     * @param  array<string, bool>  $visited
     */
    private function importFlow(
        ProjectForm $form,
        array $screensByGuid,
        string $startGuid,
        array &$visited,
        ?int $branchOwnerScreenId,
        ?int $branchOptionId,
        int &$sortOrder,
        int $depth
    ): void {
        if ($depth > 12) {
            return;
        }

        $cursor = $startGuid;

        while ($cursor !== '' && isset($screensByGuid[$cursor]) && ! isset($visited[$cursor])) {
            $visited[$cursor] = true;
            $raw = $screensByGuid[$cursor];

            $type = (string) ($raw['type'] ?? FormScreen::TYPE_TEXT);
            if ($type === FormScreen::TYPE_START) {
                $type = FormScreen::TYPE_TEXT;
            }
            if (! array_key_exists($type, FormScreen::ADDABLE_TYPE_OPTIONS)) {
                $type = FormScreen::TYPE_TEXT;
            }

            $screen = $form->screens()->create([
                'branch_owner_screen_id' => $branchOwnerScreenId,
                'branch_option_id' => $branchOptionId,
                'type' => $type,
                'title' => $this->cleanTitle((string) ($raw['title'] ?? 'Pantalla')),
                'help_text' => trim((string) ($raw['help_text'] ?? '')) ?: null,
                'is_required' => false,
                'is_return_point' => (bool) ($raw['is_return_point'] ?? false),
                'options_display' => FormScreen::DISPLAY_TEXT_ONLY,
                'max_photos' => $type === FormScreen::TYPE_PHOTO ? 1 : null,
                'sort_order' => $sortOrder++,
            ]);

            $options = is_array($raw['options'] ?? null) ? $raw['options'] : [];
            if (in_array($type, [FormScreen::TYPE_SINGLE_CHOICE, FormScreen::TYPE_MULTIPLE_CHOICE, FormScreen::TYPE_LIST_WITH_QUANTITIES], true)) {
                $optOrder = 0;
                foreach ($options as $rawOption) {
                    $label = $this->cleanTitle((string) ($rawOption['label'] ?? 'Opción'));
                    /** @var FormScreenOption $option */
                    $option = $screen->options()->create([
                        'label' => $label,
                        'sort_order' => $optOrder++,
                    ]);

                    $targetGuid = (string) ($rawOption['target_screen_guid'] ?? '');
                    if (
                        $type === FormScreen::TYPE_SINGLE_CHOICE
                        && $targetGuid !== ''
                        && isset($screensByGuid[$targetGuid])
                        && ! isset($visited[$targetGuid])
                    ) {
                        $branchOrder = 0;
                        $this->importFlow(
                            $form,
                            $screensByGuid,
                            $targetGuid,
                            $visited,
                            (int) $screen->id,
                            (int) $option->id,
                            $branchOrder,
                            $depth + 1
                        );
                    }
                }
            }

            $nextGuid = (string) ($raw['next_screen_guid'] ?? '');
            $cursor = ($nextGuid !== '' && isset($screensByGuid[$nextGuid])) ? $nextGuid : '';
        }
    }

    private function cleanTitle(string $title): string
    {
        $trimmed = trim($title);

        return $trimmed !== '' ? Str::limit($trimmed, 180, '') : 'Sin título';
    }
}
