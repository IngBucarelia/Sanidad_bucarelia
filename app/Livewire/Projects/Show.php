<?php

namespace App\Livewire\Projects;

use App\Actions\DuplicateProject;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Proyecto'])]
class Show extends Component
{
    private const TABS = ['summary', 'team', 'forms', 'devices', 'workers', 'data'];

    #[Locked]
    public int $projectId = 0;

    public string $tab = 'summary';

    public string $newMemberId = '';

    public string $newMemberRole = Project::ROLE_COLLECTOR;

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

    public function addMember(): void
    {
        $project = $this->loadProject();
        $this->authorize('manageTeam', $project);
        $this->resetValidation();

        $validated = $this->validate([
            'newMemberId' => ['required', 'integer'],
            'newMemberRole' => ['required', Rule::in(array_keys(Project::ROLE_OPTIONS))],
        ]);

        $memberId = (int) $validated['newMemberId'];
        $member = User::query()
            ->where('is_active', true)
            ->find($memberId);

        if ($member === null) {
            $this->addError('newMemberId', 'Selecciona un usuario activo.');

            return;
        }

        if ($project->members->firstWhere('id', $memberId) !== null) {
            $this->addError('newMemberId', 'El usuario ya pertenece al equipo del proyecto.');

            return;
        }

        $project->members()->attach($memberId, [
            'role' => $validated['newMemberRole'],
        ]);

        $this->newMemberId = '';
        $this->newMemberRole = Project::ROLE_COLLECTOR;
        $this->resetValidation();
        $this->showFeedback('success', 'Integrante agregado al equipo correctamente.');
    }

    public function changeMemberRole(int $userId, string $role): void
    {
        $project = $this->loadProject();
        $this->authorize('manageTeam', $project);

        if (! array_key_exists($role, Project::ROLE_OPTIONS)) {
            $this->showFeedback('error', 'El rol seleccionado no es válido.');

            return;
        }

        $member = $project->members->firstWhere('id', $userId);

        if ($member === null) {
            $this->showFeedback('error', 'El integrante seleccionado ya no pertenece al equipo.');

            return;
        }

        $currentRole = (string) ($member->pivot->role ?? '');

        if ($currentRole === $role) {
            return;
        }

        if (
            $currentRole === Project::ROLE_COORDINATOR
            && $this->coordinatorCount($project) <= 1
        ) {
            $this->showFeedback('error', 'El proyecto debe conservar al menos un coordinador.');

            return;
        }

        $project->members()->updateExistingPivot($userId, ['role' => $role]);

        $this->showFeedback('success', 'Rol del integrante actualizado correctamente.');
    }

    public function removeMember(int $userId): void
    {
        $project = $this->loadProject();
        $this->authorize('manageTeam', $project);

        $member = $project->members->firstWhere('id', $userId);

        if ($member === null) {
            $this->showFeedback('error', 'El integrante seleccionado ya no pertenece al equipo.');

            return;
        }

        if (
            ($member->pivot->role ?? null) === Project::ROLE_COORDINATOR
            && $this->coordinatorCount($project) <= 1
        ) {
            $this->showFeedback('error', 'El proyecto debe conservar al menos un coordinador.');

            return;
        }

        $project->members()->detach($userId);
        $project->unsetRelation('members');

        $actor = auth()->user();

        if ($actor instanceof User && ! $project->isVisibleTo($actor)) {
            session()->flash('success', 'Has salido del proyecto correctamente.');
            $this->redirectRoute('projects.index', navigate: true);

            return;
        }

        $this->showFeedback('success', 'Integrante retirado del equipo correctamente.');
    }

    public function render(): View
    {
        $project = $this->loadProject();

        $members = $project->members
            ->sortBy(function (User $member): string {
                $roleOrder = ($member->pivot->role ?? null) === Project::ROLE_COORDINATOR ? '0' : '1';

                return $roleOrder.mb_strtolower($member->name);
            })
            ->values();

        $coordinatorCount = $members
            ->filter(fn (User $member): bool => ($member->pivot->role ?? null) === Project::ROLE_COORDINATOR)
            ->count();

        $actor = auth()->user();
        $canManageTeam = $actor instanceof User && $actor->can('manageTeam', $project);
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

        $availableUsers = $canManageTeam
            ? User::query()
                ->where('is_active', true)
                ->whereNotIn('id', $members->pluck('id')->all())
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
            : collect();

        $availableUserOptions = $availableUsers
            ->mapWithKeys(fn (User $availableUser): array => [
                $availableUser->id => $availableUser->name.' — '.$availableUser->email,
            ])
            ->all();

        return view('livewire.projects.show', [
            'project' => $project,
            'members' => $members,
            'coordinatorCount' => $coordinatorCount,
            'canManageTeam' => $canManageTeam,
            'canManageForm' => $canManageForm,
            'canViewRecords' => $canViewRecords,
            'canManageDevices' => $canManageDevices,
            'canManageWorkers' => $canManageWorkers,
            'recordsCount' => $canViewRecords ? $project->records()->count() : 0,
            'availableUsers' => $availableUsers,
            'availableUserOptions' => $availableUserOptions,
            'versions' => $this->tab === 'forms' ? $project->versions()->with('author')->get() : collect(),
        ]);
    }

    private function loadProject(): Project
    {
        $project = Project::query()
            ->with(['creator', 'members'])
            ->withCount('members')
            ->find($this->projectId);

        if ($project === null) {
            abort(404);
        }

        $this->authorize('view', $project);

        return $project;
    }

    private function coordinatorCount(Project $project): int
    {
        return $project->members
            ->filter(fn (User $member): bool => ($member->pivot->role ?? null) === Project::ROLE_COORDINATOR)
            ->count();
    }

    private function showFeedback(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedbackMessage = $message;
        $this->feedbackKey++;
    }
}
