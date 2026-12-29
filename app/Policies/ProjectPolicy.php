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
        return $project->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('projects.create');
    }

    public function update(User $user, Project $project): bool
    {
        return $user->hasPermission('projects.update') && $this->view($user, $project);
    }

    public function manageForm(User $user, Project $project): bool
    {
        return $user->hasPermission('forms.manage') && $this->view($user, $project);
    }

    public function manageDevices(User $user, Project $project): bool
    {
        return $user->hasPermission('projects.devices.manage') && $this->view($user, $project);
    }

    public function manageWorkers(User $user, Project $project): bool
    {
        return $user->hasPermission('projects.workers.manage') && $this->view($user, $project);
    }

    public function viewRecords(User $user, Project $project): bool
    {
        if (! $user->hasPermission('records.view')) {
            return false;
        }

        return $project->isVisibleTo($user);
    }

    public function exportRecords(User $user, Project $project): bool
    {
        if (! $user->hasPermission('records.export')) {
            return false;
        }

        return $project->isVisibleTo($user);
    }

    public function viewAssignedApi(User $user, Project $project): bool
    {
        return $user->hasPermission('projects.view') && ! $project->isArchived();
    }

    public function viewAssignedApiList(User $user): bool
    {
        return $user->hasPermission('projects.view');
    }

    public function archive(User $user, Project $project): bool
    {
        return $user->hasPermission('projects.archive') && $this->view($user, $project);
    }

    public function delete(User $user, Project $project): bool
    {
        return $user->hasPermission('projects.delete') && $this->view($user, $project);
    }

    public function restore(User $user, Project $project): bool
    {
        return $user->hasPermission('projects.delete') && $this->view($user, $project);
    }
}
