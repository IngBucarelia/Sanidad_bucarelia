<?php

namespace App\Livewire\Projects;

use App\Actions\DuplicateProject;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Proyecto'])]
class Show extends Component
{
    private const TABS = ['summary', 'forms', 'devices', 'workers', 'data'];

    #[Locked]
    public int $projectId = 0;

    public string $tab = 'summary';

    public string $feedbackType = 'success';

    public string $feedbackMessage = '';

    public int $feedbackKey = 0;

    #[On('project-published')]
    public function refreshVersions(): void
    {
        // The event triggers a fresh render of the version history.
    }

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);

        $this->projectId = $project->id;

        $requestedTab = (string) request()->query('tab', 'summary');

        if (in_array($requestedTab, self::TABS, true)) {
            $this->tab = $requestedTab;
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
    }

    public function duplicateProject(): void
    {
        $project = $this->loadProject();
        $this->authorize('create', Project::class);

        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        $copy = app(DuplicateProject::class)->execute($project, $user);

        session()->flash('success', 'Proyecto duplicado correctamente. Ahora puedes editar la copia.');
        $this->redirectRoute('projects.show', ['project' => $copy->id], navigate: true);
    }

    public function archiveProject(): void
    {
        $project = $this->loadProject();
        $this->authorize('archive', $project);

        if ($project->isArchived()) {
            $this->showFeedback('error', 'El proyecto ya se encuentra archivado.');

            return;
        }

        $project->status = Project::STATUS_ARCHIVED;
        $project->save();

        $this->showFeedback('success', 'Proyecto archivado correctamente.');
    }

    public function restoreArchivedProject(): void
    {
        $project = $this->loadProject();
        $this->authorize('archive', $project);

        if (! $project->isArchived()) {
            $this->showFeedback('error', 'El proyecto no está archivado.');

            return;
        }

        $project->status = Project::STATUS_ACTIVE;
        $project->save();

        $this->showFeedback('success', 'Proyecto restaurado correctamente. Ahora está activo.');
    }

    public function deleteProject(): void
    {
        $project = $this->loadProject();
        $this->authorize('delete', $project);

        $project->delete();

        session()->flash('success', 'Proyecto eliminado correctamente. Puedes restaurarlo desde el filtro «Eliminados».');
        $this->redirectRoute('projects.index', navigate: true);
    }

    public function render(): View
    {
        $project = $this->loadProject();

        $actor = auth()->user();
        $canManageForm = $actor instanceof User && $actor->can('manageForm', $project);
        $canViewRecords = $actor instanceof User && $actor->can('viewRecords', $project);
        $canManageDevices = $actor instanceof User && $actor->can('manageDevices', $project);
        $canManageWorkers = $actor instanceof User && $actor->can('manageWorkers', $project);

        if (
            ($this->tab === 'data' && ! $canViewRecords)
            || ($this->tab === 'devices' && ! $canManageDevices)
            || ($this->tab === 'workers' && ! $canManageWorkers)
        ) {
            $this->tab = 'summary';
        }

        return view('livewire.projects.show', [
            'project' => $project,
            'canManageForm' => $canManageForm,
            'canViewRecords' => $canViewRecords,
            'canManageDevices' => $canManageDevices,
            'canManageWorkers' => $canManageWorkers,
            'recordsCount' => $canViewRecords ? $project->records()->count() : 0,
            'versions' => $this->tab === 'forms' ? $project->versions()->with('author')->get() : collect(),
        ]);
    }

    private function loadProject(): Project
    {
        $project = Project::query()
            ->with('creator')
            ->withCount([
                'workers as workers_count' => fn ($workerQuery) => $workerQuery
                    ->where('workers.is_active', true)
                    ->where('project_workers.is_active', true),
            ])
            ->find($this->projectId);

        if ($project === null) {
            abort(404);
        }

        $this->authorize('view', $project);

        return $project;
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
