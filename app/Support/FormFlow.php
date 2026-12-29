<?php

namespace App\Support;

use App\Models\FormScreen;
use App\Models\FormScreenOption;
use App\Models\ProjectForm;
use Illuminate\Support\Collection;

class FormFlow
{
    /**
     * @return array{
     *     definition: array<string, mixed>,
     *     tree: list<array<string, mixed>>,
     *     issues: list<array{type: string, title: string, message: string, screen_id: ?int}>,
     *     screen_rows: list<array<string, mixed>>,
     *     option_branches: array<int, list<array{id: int, title: string}>>,
     *     catalog_item_branches: array<int, array<int, list<array{id: int, title: string}>>>,
     *     image_paths: array<int, string>
     * }
     */
    public function build(ProjectForm $form): array
    {
        $screens = FormScreen::query()
            ->where('project_form_id', $form->id)
            ->with(['options.target', 'buttons.target', 'catalog.items'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $flowScreens = $screens
            ->groupBy(static fn (FormScreen $screen): string => $screen->flowKey())
            ->map(static fn (Collection $group): Collection => $group->sortBy([
                ['sort_order', 'asc'],
                ['id', 'asc'],
            ])->values());

        $descriptorsByScreen = [];
        $optionBranches = [];
        $catalogItemBranches = [];

        foreach ($screens as $screen) {
            $descriptors = $this->describeOptions($screen, $flowScreens);
            $descriptorsByScreen[$screen->id] = $descriptors;

            foreach ($descriptors as $descriptor) {
                $branchScreens = $descriptor['branch_screens']
                    ->map(static fn (FormScreen $branchScreen): array => [
                        'id' => (int) $branchScreen->id,
                        'title' => (string) $branchScreen->title,
                    ])
                    ->values()
                    ->all();

                if ($descriptor['option_id'] !== null) {
                    $optionBranches[$descriptor['option_id']] = $branchScreens;
                } elseif ($descriptor['catalog_item_id'] !== null) {
                    $catalogItemBranches[$screen->id][$descriptor['catalog_item_id']] = $branchScreens;
                }
            }
        }

        $mainScreens = $flowScreens->get('main', collect());
        $startScreen = $mainScreens->firstWhere('type', FormScreen::TYPE_START) ?? $mainScreens->first();
        $definitionScreens = [];
        $graphMode = $screens->contains(fn (FormScreen $screen): bool => $screen->source_guid !== null
            || (! $screen->isStart() && $screen->next_screen_id !== null)
            || $screen->buttons->isNotEmpty()
            || $screen->options->contains(fn (FormScreenOption $option): bool => $option->target_screen_id !== null));

        foreach ($screens as $screen) {
            $definitionScreens[] = [
                'id' => (int) $screen->id,
                'flowId' => $screen->flowKey(),
                'order' => (int) $screen->sort_order,
                'type' => (string) $screen->type,
                'source_type' => $screen->source_type,
                'source_guid' => $screen->source_guid,
                'source_metadata' => $screen->source_metadata ?? [],
                'title' => (string) $screen->title,
                'help' => (string) ($screen->help_text ?? ''),
                'next_screen_id' => $screen->next_screen_id !== null ? (int) $screen->next_screen_id : null,
                'is_required' => (bool) $screen->is_required,
                'is_return_point' => $screen->isReturnPoint(),
                'options_display' => array_key_exists((string) $screen->options_display, FormScreen::DISPLAY_OPTIONS)
                    ? (string) $screen->options_display
                    : FormScreen::DISPLAY_TEXT_ONLY,
                'catalog_id' => $screen->catalog_id !== null ? (int) $screen->catalog_id : null,
                'catalog_missing' => $screen->catalog_id !== null && $screen->catalog === null,
                'catalog_name' => $screen->catalog?->name,
                'min' => $this->decimalToInput($screen->min_value),
                'max' => $this->decimalToInput($screen->max_value),
                'max_photos' => max(1, (int) ($screen->max_photos ?? 1)),
                'options' => array_map(static fn (array $descriptor): array => [
                    'key' => $descriptor['key'],
                    'label' => $descriptor['label'],
                    'icon' => $descriptor['icon'],
                    'image_url' => $descriptor['image_url'],
                    'branch_flow_id' => $descriptor['branch_flow_id'],
                    'branch_screens_count' => $descriptor['branch_screens']->count(),
                    'target_screen_id' => $descriptor['target_screen_id'],
                ], $descriptorsByScreen[$screen->id]),
                'buttons' => $screen->buttons->map(fn ($button): array => [
                    'id' => (int) $button->id,
                    'label' => (string) $button->label,
                    'color' => $button->color,
                    'target_screen_id' => $button->target_screen_id !== null ? (int) $button->target_screen_id : null,
                    'source_type' => $button->source_type,
                    'source_guid' => $button->source_guid,
                ])->all(),
            ];
        }

        $definition = [
            'version' => 2,
            'graph_mode' => $graphMode,
            'startScreenId' => $startScreen !== null ? (int) $startScreen->id : null,
            'screens' => $definitionScreens,
        ];

        $visited = [];
        $tree = [];
        $rows = [];
        if ($graphMode) {
            $screenMap = $screens->keyBy('id');

            foreach ($screens as $screen) {
                $edges = [];
                if ($screen->next_screen_id !== null && $screenMap->has($screen->next_screen_id)) {
                    $edges[] = [
                        'kind' => 'screen',
                        'label' => 'Siguiente',
                        'target_id' => (int) $screen->next_screen_id,
                        'target' => (string) $screenMap->get($screen->next_screen_id)->title,
                    ];
                }
                foreach ($screen->options as $option) {
                    if ($option->target_screen_id !== null && $screenMap->has($option->target_screen_id)) {
                        $edges[] = [
                            'kind' => 'option',
                            'label' => (string) $option->label,
                            'target_id' => (int) $option->target_screen_id,
                            'target' => (string) $screenMap->get($option->target_screen_id)->title,
                        ];
                    }
                }
                foreach ($screen->buttons as $button) {
                    $edges[] = [
                        'kind' => 'button',
                        'label' => (string) $button->label,
                        'target_id' => $button->target_screen_id !== null ? (int) $button->target_screen_id : null,
                        'target' => $button->target_screen_id !== null && $screenMap->has($button->target_screen_id)
                            ? (string) $screenMap->get($button->target_screen_id)->title
                            : null,
                    ];
                }

                $rows[] = [
                    'screen' => $screen,
                    'depth' => 0,
                    'flow_key' => 'main',
                    'branch_label' => null,
                    'can_move_up' => false,
                    'can_move_down' => false,
                ];
                $tree[] = [
                    'id' => (int) $screen->id,
                    'title' => (string) $screen->title,
                    'type' => (string) $screen->type,
                    'type_label' => $screen->typeLabel(),
                    'source_type' => $screen->source_type,
                    'is_start' => $screen->isStart(),
                    'is_fixed' => $screen->isFixed(),
                    'is_return_point' => $screen->isReturnPoint(),
                    'has_issue' => false,
                    'flow_key' => 'main',
                    'branches' => [],
                    'edges' => $edges,
                ];
            }
        } else {
            $this->appendFlowNodes(
                $mainScreens,
                $descriptorsByScreen,
                $flowScreens,
                0,
                null,
                $visited,
                $tree,
                $rows,
            );
        }

        $positions = [];

        foreach ($flowScreens as $flowKey => $group) {
            foreach ($group->values() as $index => $screen) {
                $positions[(int) $screen->id] = [
                    'flow_key' => (string) $flowKey,
                    'index' => $index,
                    'count' => $group->count(),
                ];
            }
        }

        foreach ($rows as &$row) {
            /** @var FormScreen $rowScreen */
            $rowScreen = $row['screen'];
            $position = $positions[(int) $rowScreen->id] ?? null;

            if ($position === null) {
                $row['can_move_up'] = false;
                $row['can_move_down'] = false;

                continue;
            }

            if ($position['flow_key'] === 'main') {
                $row['can_move_up'] = $rowScreen->isFixed()
                    ? false
                    : $position['index'] > 2;
            } else {
                $row['can_move_up'] = $position['index'] > 0;
            }

            $row['can_move_down'] = $position['index'] < $position['count'] - 1;
        }
        unset($row);

        $issues = $this->diagnose($definition, $screens);
        $issueScreenIds = [];

        foreach ($issues as $issue) {
            if ($issue['screen_id'] !== null) {
                $issueScreenIds[$issue['screen_id']] = true;
            }
        }

        $markIssues = function (array $nodes) use (&$markIssues, $issueScreenIds): array {
            foreach ($nodes as &$node) {
                $node['has_issue'] = isset($issueScreenIds[$node['id']]);

                foreach ($node['branches'] as &$branch) {
                    $branch['screens'] = $markIssues($branch['screens']);
                }
                unset($branch);
            }
            unset($node);

            return $nodes;
        };

        $tree = $markIssues($tree);

        return [
            'definition' => $definition,
            'tree' => $tree,
            'issues' => $issues,
            'screen_rows' => $rows,
            'option_branches' => $optionBranches,
            'catalog_item_branches' => $catalogItemBranches,
            'image_paths' => $screens->flatMap(fn (FormScreen $screen) => $screen->options)
                ->filter(fn (FormScreenOption $option): bool => filled($option->image_path))
                ->mapWithKeys(fn (FormScreenOption $option): array => [$option->id => $option->image_path])
                ->all(),
        ];
    }

    /**
     * @return list<array{
     *     key: string,
     *     option_id: ?int,
     *     catalog_item_id: ?int,
     *     label: string,
     *     icon: ?string,
     *     image_url: ?string,
     *     branch_flow_id: ?string,
     *     branch_screens: Collection<int, FormScreen>
     * }>
     */
    private function describeOptions(FormScreen $screen, Collection $flowScreens): array
    {
        if (! $screen->isChoice()) {
            return [];
        }

        $descriptors = [];

        if ($screen->catalog_id !== null) {
            if ($screen->catalog === null) {
                return [];
            }

            foreach ($screen->catalog->items as $item) {
                $flowId = 'item:'.$screen->id.':'.$item->id;
                $branchScreens = $screen->isSingleChoice()
                    ? $flowScreens->get($flowId, collect())
                    : collect();

                $descriptors[] = [
                    'key' => 'item:'.$item->id,
                    'option_id' => null,
                    'catalog_item_id' => (int) $item->id,
                    'label' => (string) $item->label,
                    'icon' => null,
                    'image_url' => null,
                    'branch_flow_id' => $screen->isSingleChoice() && $branchScreens->isNotEmpty() ? $flowId : null,
                    'target_screen_id' => null,
                    'branch_screens' => $branchScreens,
                ];
            }

            return $descriptors;
        }

        foreach ($screen->options as $option) {
            /** @var FormScreenOption $option */
            $flowId = 'option:'.$option->id;
            $branchScreens = $screen->isSingleChoice()
                ? $flowScreens->get($flowId, collect())
                : collect();

            $descriptors[] = [
                'key' => 'option:'.$option->id,
                'option_id' => (int) $option->id,
                'catalog_item_id' => null,
                'label' => (string) $option->label,
                'icon' => filled($option->icon) ? (string) $option->icon : null,
                'image_url' => $option->imageUrl(),
                'branch_flow_id' => $screen->isSingleChoice() && $branchScreens->isNotEmpty() ? $flowId : null,
                'target_screen_id' => $option->target_screen_id !== null ? (int) $option->target_screen_id : null,
                'branch_screens' => $branchScreens,
            ];
        }

        return $descriptors;
    }

    /**
     * @param  Collection<int, FormScreen>  $screens
     * @param  array<int, list<array<string, mixed>>>  $descriptorsByScreen
     * @param  Collection<string, Collection<int, FormScreen>>  $flowScreens
     * @param  array<int, bool>  $visited
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<array<string, mixed>>  $rows
     */
    private function appendFlowNodes(
        Collection $screens,
        array $descriptorsByScreen,
        Collection $flowScreens,
        int $depth,
        ?string $branchLabel,
        array &$visited,
        array &$nodes,
        array &$rows,
    ): void {
        foreach ($screens as $screen) {
            if (isset($visited[$screen->id])) {
                continue;
            }

            $visited[$screen->id] = true;

            $rows[] = [
                'screen' => $screen,
                'depth' => $depth,
                'flow_key' => $screen->flowKey(),
                'branch_label' => $branchLabel,
                'can_move_up' => false,
                'can_move_down' => false,
            ];

            $branches = [];
            $descriptors = $descriptorsByScreen[$screen->id] ?? [];

            foreach ($descriptors as $descriptor) {
                if (! $screen->isSingleChoice() || $descriptor['branch_flow_id'] === null) {
                    continue;
                }

                $branchScreens = $flowScreens->get($descriptor['branch_flow_id'], collect());

                if ($branchScreens->isEmpty()) {
                    continue;
                }

                $childNodes = [];
                $this->appendFlowNodes(
                    $branchScreens,
                    $descriptorsByScreen,
                    $flowScreens,
                    $depth + 1,
                    'Rama de «'.$descriptor['label'].'»',
                    $visited,
                    $childNodes,
                    $rows,
                );

                $branches[] = [
                    'option_key' => $descriptor['key'],
                    'option_label' => $descriptor['label'],
                    'screens' => $childNodes,
                ];
            }

            $nodes[] = [
                'id' => (int) $screen->id,
                'title' => (string) $screen->title,
                'type' => (string) $screen->type,
                'type_label' => $screen->typeLabel(),
                'is_start' => $screen->isStart(),
                'is_fixed' => $screen->isFixed(),
                'is_return_point' => $screen->isReturnPoint(),
                'has_issue' => false,
                'flow_key' => $screen->flowKey(),
                'branches' => $branches,
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  Collection<int, FormScreen>  $screens
     * @return list<array{type: string, title: string, message: string, screen_id: ?int}>
     */
    private function diagnose(array $definition, Collection $screens): array
    {
        $issues = [];
        $definitionScreens = collect($definition['screens'])->keyBy('id');
        $flowIds = [];

        foreach ($definition['screens'] as $definitionScreen) {
            $flowIds[$definitionScreen['flowId']][] = [
                'id' => (int) $definitionScreen['id'],
                'order' => (int) $definitionScreen['order'],
            ];
        }

        foreach ($flowIds as $flowId => &$flowEntries) {
            usort($flowEntries, static function (array $a, array $b): int {
                return [$a['order'], $a['id']] <=> [$b['order'], $b['id']];
            });
            $flowIds[$flowId] = array_map(static fn (array $entry): int => $entry['id'], $flowEntries);
        }
        unset($flowEntries);

        $branchTrigger = [];

        foreach ($definition['screens'] as $definitionScreen) {
            foreach ($definitionScreen['options'] as $option) {
                $branchFlowId = $option['branch_flow_id'] ?? null;

                if (is_string($branchFlowId) && ! empty($flowIds[$branchFlowId]) && ! isset($branchTrigger[$branchFlowId])) {
                    $branchTrigger[$branchFlowId] = [
                        'screen_id' => (int) $definitionScreen['id'],
                        'option_key' => (string) $option['key'],
                    ];
                }
            }
        }

        $nextAfterInFlow = function (string $flowId, int $screenId, array $guard = []) use (&$nextAfterInFlow, $flowIds, $branchTrigger, $definitionScreens): ?int {
            if (isset($guard[$flowId])) {
                return null;
            }

            $guard[$flowId] = true;
            $ids = $flowIds[$flowId] ?? [];
            $index = array_search($screenId, $ids, true);

            if ($index !== false && isset($ids[$index + 1])) {
                return $ids[$index + 1];
            }

            if ($flowId === 'main') {
                return null;
            }

            $trigger = $branchTrigger[$flowId] ?? null;

            if ($trigger === null) {
                return null;
            }

            $parentScreen = $definitionScreens->get($trigger['screen_id']);

            if (! is_array($parentScreen)) {
                return null;
            }

            return $nextAfterInFlow((string) $parentScreen['flowId'], (int) $parentScreen['id'], $guard);
        };

        $edgesForScreen = function (
            array $definitionScreen,
            bool $includeSaveButtons = false,
            bool $excludeDuplicateSaveEdges = false
        ) use ($nextAfterInFlow, $flowIds, $definition): array {
            $edges = [];
            $directNext = isset($definitionScreen['next_screen_id']) && is_numeric($definitionScreen['next_screen_id'])
                ? (int) $definitionScreen['next_screen_id']
                : null;
            $saveTargets = collect($definitionScreen['buttons'] ?? [])
                ->map(fn (array $button): ?int => isset($button['target_screen_id']) && is_numeric($button['target_screen_id'])
                    ? (int) $button['target_screen_id']
                    : null)
                ->filter()
                ->all();
            $next = $directNext;
            if ($next === null && ! ($definition['graph_mode'] ?? false)) {
                $next = $nextAfterInFlow((string) $definitionScreen['flowId'], (int) $definitionScreen['id']);
            }

            if (
                $next !== null
                && ! ($excludeDuplicateSaveEdges
                    && (in_array($next, $saveTargets, true) || $definitionScreen['type'] === FormScreen::TYPE_SAVE))
            ) {
                $edges[$next] = true;
            }

            foreach ($definitionScreen['options'] as $option) {
                $target = isset($option['target_screen_id']) && is_numeric($option['target_screen_id'])
                    ? (int) $option['target_screen_id']
                    : null;
                if ($target !== null) {
                    $edges[$target] = true;

                    continue;
                }

                if (in_array($definitionScreen['type'], [
                    FormScreen::TYPE_SINGLE_CHOICE,
                    FormScreen::TYPE_SINGLE_CHOICE_WITH_NUMBER,
                ], true)) {
                    $branchFlowId = $option['branch_flow_id'] ?? null;

                    if (is_string($branchFlowId) && ! empty($flowIds[$branchFlowId])) {
                        $edges[(int) $flowIds[$branchFlowId][0]] = true;
                    }
                }
            }

            if ($includeSaveButtons) {
                foreach ($definitionScreen['buttons'] ?? [] as $button) {
                    if (isset($button['target_screen_id']) && is_numeric($button['target_screen_id'])) {
                        $edges[(int) $button['target_screen_id']] = true;
                    }
                }
            }

            return array_keys($edges);
        };

        $startId = $definition['startScreenId'];
        $reachable = [];

        if (is_int($startId) && $definitionScreens->has($startId)) {
            $queue = [$startId];
            $reachable[$startId] = true;

            while ($queue !== []) {
                $currentId = array_shift($queue);
                $currentScreen = $definitionScreens->get($currentId);

                if (! is_array($currentScreen)) {
                    continue;
                }

                foreach ($edgesForScreen($currentScreen, true) as $nextId) {
                    if ($definitionScreens->has($nextId) && ! isset($reachable[$nextId])) {
                        $reachable[$nextId] = true;
                        $queue[] = $nextId;
                    }
                }
            }
        }

        foreach ($definition['screens'] as $definitionScreen) {
            $screenId = (int) $definitionScreen['id'];

            if (! isset($reachable[$screenId])) {
                $title = $this->screenLabel($definitionScreen);
                $issues[] = [
                    'type' => 'unreachable',
                    'title' => 'Pantalla inalcanzable',
                    'message' => "La pantalla {$title} no se puede alcanzar desde el inicio. Revisa si la opción que abre esa rama todavía está disponible en su pantalla.",
                    'screen_id' => $screenId,
                ];
            }
        }

        $color = [];
        $stack = [];
        $cycleReported = false;

        $visit = function (int $screenId) use (&$visit, &$color, &$stack, &$cycleReported, $edgesForScreen, $definitionScreens, &$issues): void {
            if ($cycleReported) {
                return;
            }

            $color[$screenId] = 1;
            $stack[] = $screenId;
            $definitionScreen = $definitionScreens->get($screenId);

            if (is_array($definitionScreen)) {
                foreach ($edgesForScreen($definitionScreen, false, true) as $nextId) {
                    if (! $definitionScreens->has($nextId)) {
                        continue;
                    }

                    $nextColor = $color[$nextId] ?? 0;

                    if ($nextColor === 0) {
                        $visit($nextId);
                    } elseif ($nextColor === 1) {
                        $position = array_search($nextId, $stack, true);
                        $cycleIds = array_slice($stack, $position === false ? 0 : $position);
                        $cycleNames = array_map(
                            fn (int $id): string => $this->screenLabel((array) $definitionScreens->get($id)),
                            $cycleIds,
                        );
                        $cycleNames[] = $this->screenLabel((array) $definitionScreens->get($nextId));
                        $issues[] = [
                            'type' => 'cycle',
                            'title' => 'Ciclo en el flujo',
                            'message' => 'Hay un ciclo en el flujo: '.implode(' → ', $cycleNames).'. La persona quedaría dando vueltas sin poder terminar el formulario.',
                            'screen_id' => $nextId,
                        ];
                        $cycleReported = true;

                        return;
                    }
                }
            }

            array_pop($stack);
            $color[$screenId] = 2;
        };

        foreach ($definition['screens'] as $definitionScreen) {
            $screenId = (int) $definitionScreen['id'];

            if (($color[$screenId] ?? 0) === 0) {
                $visit($screenId);
            }

            if ($cycleReported) {
                break;
            }
        }

        foreach ($screens as $screen) {
            if ($screen->isSave() && $screen->buttons->isEmpty()) {
                $issues[] = [
                    'type' => 'empty_list',
                    'title' => 'Pantalla sin botones',
                    'message' => 'La pantalla «'.($screen->title !== '' ? $screen->title : 'Sin título').'» no tiene botones de Guardar.',
                    'screen_id' => (int) $screen->id,
                ];

                continue;
            }

            if (! $screen->isChoice()) {
                continue;
            }

            $screenTitle = '«'.((string) $screen->title !== '' ? (string) $screen->title : 'Sin título').'»';

            if ($screen->catalog_id !== null) {
                if ($screen->catalog === null) {
                    $issues[] = [
                        'type' => 'empty_list',
                        'title' => 'Lista vacía',
                        'message' => "La pantalla {$screenTitle} usa una lista que ya no está disponible. Elige otra lista o escribe opciones propias.",
                        'screen_id' => (int) $screen->id,
                    ];
                } elseif ($screen->catalog->items->isEmpty()) {
                    $catalogName = (string) $screen->catalog->name;
                    $issues[] = [
                        'type' => 'empty_list',
                        'title' => 'Lista vacía',
                        'message' => "La pantalla {$screenTitle} usa la lista «{$catalogName}», que está vacía. Agrega elementos a la lista o escribe opciones propias.",
                        'screen_id' => (int) $screen->id,
                    ];
                }

                continue;
            }

            if ($screen->options->isEmpty()) {
                $issues[] = [
                    'type' => 'empty_list',
                    'title' => 'Lista vacía',
                    'message' => "La pantalla {$screenTitle} no tiene opciones. Agrega al menos una opción para que la persona pueda responder.",
                    'screen_id' => (int) $screen->id,
                ];
            }
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $definitionScreen
     */
    private function screenLabel(array $definitionScreen): string
    {
        $title = trim((string) ($definitionScreen['title'] ?? ''));

        return '«'.($title !== '' ? $title : 'Sin título').'»';
    }

    private function decimalToInput($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $string = (string) $value;

        if (str_contains($string, '.')) {
            $string = rtrim(rtrim($string, '0'), '.');
        }

        return $string === '-0' ? '0' : $string;
    }
}
