<?php

namespace App\Livewire\Projects;

use App\Actions\DuplicateProject;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app', ['title' => 'Proyectos'])]
class Index extends Component
{
    use WithPagination;

    private const PER_PAGE = 9;

    private const STATUSES = [
        'all',
        Project::STATUS_DRAFT,
        Project::STATUS_ACTIVE,
        Project::STATUS_ARCHIVED,
        'trashed',
    ];

    public string $search = '';

    public string $status = 'all';

    public string $feedbackType = 'success';

    public string $feedbackMessage = '';

    public int $feedbackKey = 0;

    #[Locked]
    public ?int $editingProjectId = null;

    public string $editName = '';

    public string $editDescription = '';

    public string $editIcon = 'folder';

    public string $editColor = '#1F5C33';

    public string $editStatus = Project::STATUS_DRAFT;

    public ?string $editStartDate = null;

    public ?string $editEndDate = null;

    public function boot(): void
    {
        $this->authorize('viewAny', Project::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status = 'all';
        $this->resetPage();
    }

    public function duplicateProject(int $projectId): void
    {
        $project = Project::find($projectId);

        if ($project === null) {
            $this->showFeedback('error', 'El proyecto seleccionado ya no está disponible.');

            return;
        }

        $this->authorize('view', $project);
        $this->authorize('create', Project::class);

        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        $copy = app(DuplicateProject::class)->execute($project, $user);

        session()->flash('success', 'Proyecto duplicado correctamente. Ahora puedes editar la copia.');
        $this->redirectRoute('projects.show', ['project' => $copy->id], navigate: true);
    }

    public function editProject(int $projectId): void
    {
        $project = $this->findProject($projectId);
        if ($project === null) {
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

        $project = $this->findProject($this->editingProjectId);
        if ($project === null) {
            return;
        }

        $this->authorize('update', $project);
        $this->prepareEditFields();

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

        $this->resetPage();
        $this->closeProjectEditor();
        $this->showFeedback('success', 'Proyecto actualizado correctamente.');
    }

    public function activateProject(int $projectId): void
    {
        $project = $this->findProject($projectId);
        if ($project === null) {
            return;
        }

        $this->authorize('update', $project);

        if ($project->status !== Project::STATUS_DRAFT) {
            $this->showFeedback('error', 'Solo se pueden activar directamente proyectos en borrador.');

            return;
        }

        $project->update(['status' => Project::STATUS_ACTIVE]);
        $this->resetPage();
        $this->showFeedback('success', 'Proyecto activado correctamente.');
    }

    public function closeProjectEditor(): void
    {
        $this->editingProjectId = null;
        $this->resetValidation();
        $this->dispatch('close-modal', 'project-edit-modal');
    }

    public function archiveProject(int $projectId): void
    {
        $project = $this->findProject($projectId);

        if ($project === null) {
            return;
        }

        $this->authorize('archive', $project);

        if ($project->isArchived()) {
            $this->showFeedback('error', 'El proyecto ya se encuentra archivado.');

            return;
        }

        $project->status = Project::STATUS_ARCHIVED;
        $project->save();

        if (in_array($this->status, [Project::STATUS_DRAFT, Project::STATUS_ACTIVE, Project::STATUS_ARCHIVED], true)) {
            $this->resetPage();
        }

        $this->showFeedback('success', 'Proyecto archivado correctamente.');
    }

    public function restoreArchivedProject(int $projectId): void
    {
        $project = $this->findProject($projectId);

        if ($project === null) {
            return;
        }

        $this->authorize('archive', $project);

        if (! $project->isArchived()) {
            $this->showFeedback('error', 'El proyecto no está archivado.');

            return;
        }

        $project->status = Project::STATUS_ACTIVE;
        $project->save();

        if (in_array($this->status, [Project::STATUS_DRAFT, Project::STATUS_ACTIVE, Project::STATUS_ARCHIVED], true)) {
            $this->resetPage();
        }

        $this->showFeedback('success', 'Proyecto restaurado correctamente. Ahora está activo.');
    }

    public function deleteProject(int $projectId): void
    {
        $project = $this->findProject($projectId);

        if ($project === null) {
            return;
        }

        $this->authorize('delete', $project);

        $project->delete();

        $this->resetPage();
        $this->showFeedback('success', 'Proyecto eliminado correctamente. Puedes restaurarlo desde el filtro «Eliminados».');
    }

    public function restoreProject(int $projectId): void
    {
        $project = Project::onlyTrashed()->find($projectId);

        if ($project === null) {
            $this->showFeedback('error', 'El proyecto seleccionado ya no está disponible para restaurar.');

            return;
        }

        $this->authorize('restore', $project);

        $project->restore();

        $this->resetPage();
        $this->showFeedback('success', 'Proyecto restaurado correctamente.');
    }

    public function render(): View
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $canViewTrashed = $user->hasPermission('projects.delete');
        $allowedStatuses = self::STATUSES;

        if (! $canViewTrashed) {
            $allowedStatuses = array_values(array_diff($allowedStatuses, ['trashed']));
        }

        $status = in_array($this->status, $allowedStatuses, true) ? $this->status : 'all';
        $search = trim($this->search);

        $query = $status === 'trashed' ? Project::onlyTrashed() : Project::query();

        $query->visibleTo($user)
            ->withCount([
                'workers as workers_count' => fn ($workerQuery) => $workerQuery
                    ->where('workers.is_active', true)
                    ->where('project_workers.is_active', true),
            ]);

        if (in_array($status, [Project::STATUS_DRAFT, Project::STATUS_ACTIVE, Project::STATUS_ARCHIVED], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search): void {
                $searchQuery->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $projects = $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return view('livewire.projects.index', [
            'projects' => $projects,
            'status' => $status,
            'hasSearch' => $search !== '',
            'hasFilters' => $search !== '' || $status !== 'all',
            'canViewTrashed' => $canViewTrashed,
            'iconOptions' => Project::ICON_OPTIONS,
            'projectStatusOptions' => Project::STATUS_OPTIONS,
        ]);
    }

    private function findProject(int $projectId): ?Project
    {
        $project = Project::find($projectId);

        if ($project === null) {
            $this->showFeedback('error', 'El proyecto seleccionado ya no está disponible.');

            return null;
        }

        return $project;
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }

    private function prepareEditFields(): void
    {
        $this->editName = trim($this->editName);
        $this->editDescription = trim($this->editDescription);
        $this->editIcon = trim($this->editIcon);
        $this->editColor = strtoupper(trim($this->editColor));
        $this->editStatus = trim($this->editStatus);
        $this->editStartDate = $this->blankToNull($this->editStartDate);
        $this->editEndDate = $this->blankToNull($this->editEndDate);
    }

    private function blankToNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
