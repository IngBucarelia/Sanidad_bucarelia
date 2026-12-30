<?php

namespace App\Livewire\Projects\Concerns;

use App\Models\Project;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

trait InteractsWithProjectEditor
{
    #[Locked]
    public ?int $editingProjectId = null;

    public string $editName = '';

    public string $editDescription = '';

    public string $editIcon = 'folder';

    public string $editColor = '#1F5C33';

    public string $editStatus = Project::STATUS_DRAFT;

    public ?string $editStartDate = null;

    public ?string $editEndDate = null;

    public function editProject(int $projectId): void
    {
        $project = Project::find($projectId);

        if ($project === null) {
            $this->showFeedback('error', 'El proyecto seleccionado ya no está disponible.');

            return;
        }

        $this->authorize('update', $project);

        $this->editingProjectId = $project->id;
        $this->editName = $project->name;
        $this->editDescription = (string) ($project->description ?? '');
        $this->editIcon = $project->icon ?: 'folder';
        $this->editColor = $project->colorHex();
        $this->editStatus = $project->status;
        $this->editStartDate = $project->start_date?->format('Y-m-d');
        $this->editEndDate = $project->end_date?->format('Y-m-d');
        $this->resetValidation();

        $this->dispatch('open-modal', 'project-edit-modal');
    }

    public function saveProject(): void
    {
        abort_if($this->editingProjectId === null, 422, 'Selecciona un proyecto para editar.');

        $project = Project::find($this->editingProjectId);

        if ($project === null) {
            $this->showFeedback('error', 'El proyecto seleccionado ya no está disponible.');

            return;
        }

        $this->authorize('update', $project);
        $this->prepareProjectEditorFields();

        $rules = [
            'editName' => ['required', 'string', 'max:255'],
            'editDescription' => ['nullable', 'string', 'max:2000'],
            'editIcon' => ['required', 'string', Rule::in(array_keys(Project::ICON_OPTIONS))],
            'editColor' => ['required', 'string', 'regex:/^#[0-9A-F]{6}$/'],
            'editStatus' => ['required', 'string', Rule::in(array_keys(Project::STATUS_OPTIONS))],
            'editStartDate' => ['nullable', 'date_format:Y-m-d'],
            'editEndDate' => ['nullable', 'date_format:Y-m-d'],
        ];

        if (filled($this->editStartDate)) {
            $rules['editEndDate'][] = 'after_or_equal:editStartDate';
        }

        $validated = $this->validate($rules, [
            'editColor.regex' => 'Selecciona un color válido.',
            'editEndDate.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
        ], [
            'editName' => 'nombre del proyecto',
            'editDescription' => 'descripción',
            'editIcon' => 'icono',
            'editColor' => 'color',
            'editStatus' => 'estado',
            'editStartDate' => 'fecha de inicio',
            'editEndDate' => 'fecha de fin',
        ]);

        if (
            $project->status !== $validated['editStatus']
            && ($project->isArchived() || $validated['editStatus'] === Project::STATUS_ARCHIVED)
        ) {
            $this->authorize('archive', $project);
        }

        $project->update([
            'name' => $validated['editName'],
            'description' => filled($validated['editDescription'] ?? null)
                ? $validated['editDescription']
                : null,
            'icon' => $validated['editIcon'],
            'color' => $validated['editColor'],
            'status' => $validated['editStatus'],
            'start_date' => filled($validated['editStartDate'] ?? null)
                ? $validated['editStartDate']
                : null,
            'end_date' => filled($validated['editEndDate'] ?? null)
                ? $validated['editEndDate']
                : null,
        ]);

        $this->afterProjectEditorSaved($project);
        $this->closeProjectEditor();
        $this->showFeedback('success', 'Proyecto actualizado correctamente.');
    }

    public function closeProjectEditor(): void
    {
        $this->editingProjectId = null;
        $this->resetValidation();
        $this->dispatch('close-modal', 'project-edit-modal');
    }

    protected function afterProjectEditorSaved(Project $project): void
    {
        // Components can override this hook when their result list needs refreshing.
    }

    private function prepareProjectEditorFields(): void
    {
        $this->editName = trim($this->editName);
        $this->editDescription = trim($this->editDescription);
        $this->editIcon = trim($this->editIcon);
        $this->editColor = strtoupper(trim($this->editColor));
        $this->editStatus = trim($this->editStatus);
        $this->editStartDate = $this->blankProjectEditorDate($this->editStartDate);
        $this->editEndDate = $this->blankProjectEditorDate($this->editEndDate);
    }

    private function blankProjectEditorDate(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
