<?php

namespace App\Services;

use App\Models\ProjectVersion;
use Illuminate\Validation\ValidationException;

class RecordUploadValidator
{
    /**
     * Validate answers and photo counts against the EXACT published form version
     * used when the collector captured the record (even if a newer version exists).
     *
     * @param  array<string, mixed>  $answers
     * @param  array<int, array<string, mixed>>  $photosMeta
     */
    public function validateAgainstVersion(
        ProjectVersion $version,
        array $answers,
        array $photosMeta,
        array $flowPath = []
    ): void
    {
        $definition = is_array($version->definition) ? $version->definition : [];
        $rawScreens = is_array($definition['screens'] ?? null) ? $definition['screens'] : [];

        $screensById = [];
        $flowGroups = [];

        foreach ($rawScreens as $raw) {
            $id = (int) ($raw['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }

            $flowId = is_string($raw['flowId'] ?? null) && $raw['flowId'] !== '' ? $raw['flowId'] : 'main';
            $screen = $raw;
            $screen['id'] = $id;
            $screen['flowId'] = $flowId;
            $screen['order'] = (int) ($raw['order'] ?? 0);
            $screen['type'] = (string) ($raw['type'] ?? '');
            $screen['title'] = trim((string) ($raw['title'] ?? '')) !== '' ? trim((string) $raw['title']) : "Pantalla #{$id}";
            $screen['is_required'] = (bool) ($raw['is_required'] ?? false);
            $screen['options'] = is_array($raw['options'] ?? null) ? $raw['options'] : [];
            $screen['next_screen_id'] = isset($raw['next_screen_id']) && is_numeric($raw['next_screen_id'])
                ? (int) $raw['next_screen_id']
                : null;
            $screen['buttons'] = is_array($raw['buttons'] ?? null) ? $raw['buttons'] : [];

            $screensById[$id] = $screen;
            $flowGroups[$flowId][] = $screen;
        }

        $flowIds = [];
        foreach ($flowGroups as $flowId => $group) {
            usort($group, fn (array $a, array $b): int => ($a['order'] <=> $b['order']) ?: ($a['id'] <=> $b['id']));
            $flowIds[$flowId] = array_column($group, 'id');
        }

        // Count photos per screen_id
        $photosPerScreen = [];
        foreach ($photosMeta as $meta) {
            $screenId = (int) ($meta['screen_id'] ?? 0);
            $photosPerScreen[$screenId] = ($photosPerScreen[$screenId] ?? 0) + 1;
        }

        $errors = [];

        // Validate every submitted screen value against its definition
        foreach ($answers as $rawScreenId => $value) {
            $screenId = (int) $rawScreenId;
            $screen = $screensById[$screenId] ?? null;

            if ($screen === null || in_array($screen['type'], ['start', 'worker_document'], true)) {
                continue;
            }

            $type = $screen['type'];
            $title = $screen['title'];

            if ($type === 'single_choice') {
                if ($value === null || $value === '') {
                    continue;
                }
                $validKeys = array_map(fn (array $opt): string => (string) ($opt['key'] ?? ''), $screen['options']);
                if (! in_array((string) $value, $validKeys, true)) {
                    $errors["answers.{$screenId}"] = ["La opción seleccionada en «{$title}» no es válida para la versión v{$version->number}."];
                }
            } elseif ($type === 'single_choice_with_number') {
                if ($value === null || $value === '') {
                    continue;
                }
                if (! is_array($value)) {
                    $errors["answers.{$screenId}"] = ["La respuesta de «{$title}» debe incluir una opción y su valor."];
                    continue;
                }

                $optionKey = trim((string) ($value['option'] ?? ''));
                $rawNumber = $value['value'] ?? '';
                $validKeys = array_map(fn (array $opt): string => (string) ($opt['key'] ?? ''), $screen['options']);

                if ($optionKey === '' || ! in_array($optionKey, $validKeys, true)) {
                    $errors["answers.{$screenId}"] = ["La opción seleccionada en «{$title}» no es válida para la versión v{$version->number}."];
                    continue;
                }

                if ($rawNumber === null || trim((string) $rawNumber) === '' || ! is_numeric($rawNumber)) {
                    $errors["answers.{$screenId}"] = ["El valor de «{$title}» debe ser un número."];
                    continue;
                }

                $number = (float) $rawNumber;
                if (! is_finite($number)) {
                    $errors["answers.{$screenId}"] = ["El valor de «{$title}» debe ser un número válido."];
                    continue;
                }
                if (isset($screen['min']) && $screen['min'] !== '' && $screen['min'] !== null && $number < (float) $screen['min']) {
                    $errors["answers.{$screenId}"] = ["El número en «{$title}» debe ser mayor o igual a {$screen['min']}."];
                }
                if (isset($screen['max']) && $screen['max'] !== '' && $screen['max'] !== null && $number > (float) $screen['max']) {
                    $errors["answers.{$screenId}"] = ["El número en «{$title}» debe ser menor o igual a {$screen['max']}."];
                }
            } elseif ($type === 'multiple_choice') {
                if ($value === null || $value === []) {
                    continue;
                }
                if (! is_array($value)) {
                    $errors["answers.{$screenId}"] = ["La respuesta de «{$title}» debe ser una lista de opciones."];
                    continue;
                }
                $validKeys = array_map(fn (array $opt): string => (string) ($opt['key'] ?? ''), $screen['options']);
                foreach ($value as $selected) {
                    if (! in_array((string) $selected, $validKeys, true)) {
                        $errors["answers.{$screenId}"] = ["Una opción seleccionada en «{$title}» no es válida para la versión v{$version->number}."];
                        break;
                    }
                }
            } elseif ($type === 'list_with_quantities') {
                if ($value === null || $value === '') {
                    continue;
                }
                if (! is_array($value)) {
                    $errors["answers.{$screenId}"] = ["Las cantidades en «{$title}» deben ser una lista por opción."];
                    continue;
                }
                $validKeys = array_map(fn (array $opt): string => (string) ($opt['key'] ?? ''), $screen['options']);
                $hasInvalidKey = false;
                $hasInvalidQuantity = false;
                foreach ($value as $optionKey => $rawQuantity) {
                    if (! in_array((string) $optionKey, $validKeys, true)) {
                        $hasInvalidKey = true;
                        break;
                    }
                    if ($this->nonNegativeInteger($rawQuantity) === null) {
                        $hasInvalidQuantity = true;
                        break;
                    }
                }
                if ($hasInvalidKey) {
                    $errors["answers.{$screenId}"] = ["Una opción de «{$title}» no es válida para la versión v{$version->number}."];
                } elseif ($hasInvalidQuantity) {
                    $errors["answers.{$screenId}"] = ["Las cantidades en «{$title}» deben ser números enteros mayores o iguales a 0."];
                }
            } elseif ($type === 'number') {
                if ($value === null || trim((string) $value) === '') {
                    continue;
                }
                if (! is_numeric($value)) {
                    $errors["answers.{$screenId}"] = ["El valor en «{$title}» debe ser un número."];
                    continue;
                }
                $num = (float) $value;
                if (isset($screen['min']) && $screen['min'] !== '' && $screen['min'] !== null && $num < (float) $screen['min']) {
                    $errors["answers.{$screenId}"] = ["El número en «{$title}» debe ser mayor o igual a {$screen['min']}."];
                }
                if (isset($screen['max']) && $screen['max'] !== '' && $screen['max'] !== null && $num > (float) $screen['max']) {
                    $errors["answers.{$screenId}"] = ["El número en «{$title}» debe ser menor o igual a {$screen['max']}."];
                }
            } elseif ($type === 'date') {
                if ($value !== null && trim((string) $value) !== '' && strtotime((string) $value) === false) {
                    $errors["answers.{$screenId}"] = ["La fecha en «{$title}» no es válida."];
                }
            }
        }

        // Validate photo limits for every photo screen
        foreach ($screensById as $screenId => $screen) {
            if ($screen['type'] !== 'photo') {
                continue;
            }
            $maxPhotos = max(1, (int) ($screen['max_photos'] ?? 1));
            $count = $photosPerScreen[$screenId] ?? 0;

            if ($count > $maxPhotos) {
                $errors["photos.{$screenId}"] = ["La pantalla «{$screen['title']}» permite máximo {$maxPhotos} foto(s)."];
            }
        }

        // Walk the submitted flow path from startScreenId to ensure required screens on the actual path are answered
        $branchTrigger = [];
        foreach ($screensById as $screen) {
            foreach ($screen['options'] as $opt) {
                $branchFlowId = $opt['branch_flow_id'] ?? null;
                if (is_string($branchFlowId) && ! empty($flowIds[$branchFlowId]) && ! isset($branchTrigger[$branchFlowId])) {
                    $branchTrigger[$branchFlowId] = ['screenId' => $screen['id']];
                }
            }
        }

        $startId = (int) ($definition['startScreenId'] ?? 0);
        if (! isset($screensById[$startId])) {
            $startId = $flowIds['main'][0] ?? 0;
        }

        $visitedPath = array_values(array_filter(
            array_map('intval', $flowPath),
            fn (int $screenId): bool => isset($screensById[$screenId])
        ));

        if ($visitedPath !== [] && (int) $visitedPath[0] !== (int) ($definition['startScreenId'] ?? 0)) {
            throw ValidationException::withMessages([
                'flow_path' => ['El recorrido enviado no comienza en la pantalla de inicio.'],
            ]);
        }

        for ($index = 1; $index < count($visitedPath); $index++) {
            $fromId = $visitedPath[$index - 1];
            $toId = $visitedPath[$index];
            if (! $this->isAllowedTransition(
                $screensById[$fromId] ?? [],
                $toId,
                $answers[(string) $fromId] ?? $answers[$fromId] ?? null,
                $flowIds,
                $branchTrigger,
                $screensById,
                (bool) ($definition['graph_mode'] ?? false)
            )) {
                throw ValidationException::withMessages([
                    'flow_path' => ["El recorrido contiene un salto no permitido hacia la pantalla #{$toId}."],
                ]);
            }
        }
        $cursor = $visitedPath !== [] ? $visitedPath[0] : $startId;
        $visited = [];

        $pathCursor = 0;
        while ($cursor > 0 && isset($screensById[$cursor]) && ! isset($visited[$cursor])) {
            $visited[$cursor] = true;
            $screen = $screensById[$cursor];
            $type = $screen['type'];
            $value = $answers[(string) $cursor] ?? $answers[$cursor] ?? null;

            if ($screen['is_required'] && ! in_array($type, ['start', 'worker_document'], true)) {
                $isMissing = match ($type) {
                    'single_choice' => $value === null || $value === '',
                    'single_choice_with_number' => ! $this->hasChoiceWithNumberAnswer($value),
                    'multiple_choice' => ! is_array($value) || count($value) === 0,
                    'list_with_quantities' => ! $this->hasPositiveQuantity($value),
                    'number', 'text', 'date' => $value === null || trim((string) $value) === '',
                    'photo' => ($photosPerScreen[$cursor] ?? 0) < 1,
                    default => false,
                };

                if ($isMissing && ! isset($errors["answers.{$cursor}"]) && ! isset($errors["photos.{$cursor}"])) {
                    $errors["answers.{$cursor}"] = ["Falta responder la pantalla obligatoria «{$screen['title']}»."];
                }
            }

            // Compute next screen matching Phase 8 navigation rules
            $next = null;
            if (in_array($type, ['single_choice', 'single_choice_with_number'], true)) {
                $selectedOptionKey = $this->selectedOptionKey($type, $value);
                foreach ($screen['options'] as $opt) {
                    if ($selectedOptionKey !== null && (string) ($opt['key'] ?? '') === $selectedOptionKey) {
                        $targetScreenId = isset($opt['target_screen_id']) && is_numeric($opt['target_screen_id'])
                            ? (int) $opt['target_screen_id']
                            : null;
                        if ($targetScreenId !== null && isset($screensById[$targetScreenId])) {
                            $next = $targetScreenId;
                            break;
                        }

                        $branchFlowId = $opt['branch_flow_id'] ?? null;
                        if (is_string($branchFlowId) && ! empty($flowIds[$branchFlowId])) {
                            $next = $flowIds[$branchFlowId][0];
                        }
                        break;
                    }
                }
            }

            if ($next === null) {
                $next = $screen['next_screen_id'] ?? null;
            }

            if ($next === null && $visitedPath === [] && ! ($definition['graph_mode'] ?? false)) {
                $next = $this->nextAfterInFlow($flowIds, $branchTrigger, $screensById, $screen['flowId'], $screen['id'], []);
            }

            if ($visitedPath !== []) {
                $pathCursor++;
                $next = $visitedPath[$pathCursor] ?? null;
            }

            $cursor = $next ?? 0;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function nonNegativeInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }

        if (is_float($value)) {
            if (! is_finite($value) || $value < 0 || floor($value) !== $value || $value > PHP_INT_MAX) {
                return null;
            }

            return (int) $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '' || preg_match('/^\d+$/', $trimmed) !== 1) {
                return null;
            }

            $integer = filter_var($trimmed, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

            return $integer === false ? null : $integer;
        }

        return null;
    }

    private function hasPositiveQuantity(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        foreach ($value as $rawQuantity) {
            $quantity = $this->nonNegativeInteger($rawQuantity);

            if ($quantity !== null && $quantity > 0) {
                return true;
            }
        }

        return false;
    }

    private function selectedOptionKey(string $type, mixed $answer): ?string
    {
        if ($type === 'single_choice_with_number') {
            if (! is_array($answer)) {
                return null;
            }

            $option = trim((string) ($answer['option'] ?? ''));

            return $option !== '' ? $option : null;
        }

        if ($answer === null || $answer === '' || is_array($answer) || is_object($answer)) {
            return null;
        }

        return (string) $answer;
    }

    private function hasChoiceWithNumberAnswer(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        $option = trim((string) ($value['option'] ?? ''));
        $number = $value['value'] ?? null;

        return $option !== '' && $number !== null && trim((string) $number) !== '' && is_numeric($number);
    }

    /**
     * @param  array<string, mixed>  $screen
     * @param  array<string, list<int>>  $flowIds
     * @param  array<string, array{screenId: int}>  $branchTrigger
     * @param  array<int, array<string, mixed>>  $screensById
     */
    private function isAllowedTransition(
        array $screen,
        int $targetId,
        mixed $answer,
        array $flowIds,
        array $branchTrigger,
        array $screensById,
        bool $graphMode
    ): bool {
        if ($screen === []) {
            return false;
        }

        if (($screen['next_screen_id'] ?? null) === $targetId) {
            return true;
        }

        foreach ($screen['options'] as $option) {
            $optionTarget = isset($option['target_screen_id']) && is_numeric($option['target_screen_id'])
                ? (int) $option['target_screen_id']
                : null;
            $selectedKey = $this->selectedOptionKey((string) ($screen['type'] ?? ''), $answer);
            $selected = $selectedKey !== null
                ? (string) ($option['key'] ?? '') === $selectedKey
                : false;

            if (
                $screen['type'] === 'multiple_choice'
                && is_array($answer)
                && in_array((string) ($option['key'] ?? ''), array_map('strval', $answer), true)
            ) {
                $selected = true;
            }

            if ($selected && $optionTarget === $targetId) {
                return true;
            }

            $branchFlowId = $option['branch_flow_id'] ?? null;
            if (
                $selected
                && is_string($branchFlowId)
                && ($flowIds[$branchFlowId][0] ?? null) === $targetId
            ) {
                return true;
            }
        }

        foreach ($screen['buttons'] as $button) {
            if (isset($button['target_screen_id']) && (int) $button['target_screen_id'] === $targetId) {
                return true;
            }
        }

        $fallback = $graphMode
            ? null
            : $this->nextAfterInFlow(
                $flowIds,
                $branchTrigger,
                $screensById,
                (string) $screen['flowId'],
                (int) $screen['id'],
                []
            );

        return $fallback === $targetId;
    }

    /**
     * @param  array<string, list<int>>  $flowIds
     * @param  array<string, array{screenId: int}>  $branchTrigger
     * @param  array<int, array<string, mixed>>  $screensById
     * @param  array<string, bool>  $guard
     */
    private function nextAfterInFlow(array $flowIds, array $branchTrigger, array $screensById, string $flowId, int $screenId, array $guard): ?int
    {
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

        $parent = $screensById[$trigger['screenId']] ?? null;
        if ($parent === null) {
            return null;
        }

        return $this->nextAfterInFlow($flowIds, $branchTrigger, $screensById, $parent['flowId'], $parent['id'], $guard);
    }
}
