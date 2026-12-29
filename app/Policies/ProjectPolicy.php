<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('projects.view');
    }

    public function view(User $user, Project $project): bool
    {
        if (! $user->hasPermission('projects.view')) {
            return false;
        }

        return $user->isAdmin() || $project->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('projects.create');
    }

    public function update(User $user, Project $project): bool
    {
        return $this->canCoordinate($user, $project, 'projects.update');
    }

    public function manageTeam(User $user, Project $project): bool
    {
        return $this->canCoordinate($user, $project, 'projects.team.manage');
    }

    public function manageForm(User $user, Project $project): bool
    {
        return $user->hasPermission('forms.manage') && $this->view($user, $project);
    }

    public function manageDevices(User $user, Project $project): bool
    {
        return $this->canCoordinate($user, $project, 'projects.devices.manage');
    }

    public function manageWorkers(User $user, Project $project): bool
    {
        return $this->canCoordinate($user, $project, 'projects.workers.manage');
    }

    public function viewRecords(User $user, Project $project): bool
    {
        if (! $user->hasPermission('records.view')) {
            return false;
        }

        return $user->isAdmin() || $project->isVisibleTo($user);
    }

    public function exportRecords(User $user, Project $project): bool
    {
        if (! $user->hasPermission('records.export')) {
            return false;
        }

        return $user->isAdmin() || $project->isVisibleTo($user);
    }

    public function viewAssignedApi(User $user, Project $project): bool
    {
        return $user->is_active && ! $project->isArchived() && $project->hasMember($user);
    }

    public function viewAssignedApiList(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function archive(User $user, Project $project): bool
    {
        return $this->canCoordinate($user, $project, 'projects.archive');
    }

    public function delete(User $user, Project $project): bool
    {
        return $this->canCoordinate($user, $project, 'projects.delete');
    }

    public function restore(User $user, Project $project): bool
    {
        return $this->canCoordinate($user, $project, 'projects.delete');
    }

    private function canCoordinate(User $user, Project $project, string $permission): bool
    {
        if (! $user->hasPermission($permission)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $project->isVisibleTo($user) && $project->isCoordinator($user);
    }
}
