<?php

namespace App\Policies;

use App\Models\FieldReport;
use App\Models\Project;
use App\Models\User;

class FieldReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('field_reports.view');
    }

    public function view(User $user, FieldReport $fieldReport): bool
    {
        return $user->hasPermission('field_reports.view')
            && $fieldReport->project?->isVisibleTo($user) === true;
    }

    public function create(User $user, Project $project): bool
    {
        return $user->hasPermission('field_reports.create')
            && $project->isVisibleTo($user);
    }

    public function update(User $user, FieldReport $fieldReport): bool
    {
        return $user->hasPermission('field_reports.update')
            && $this->view($user, $fieldReport);
    }

    public function delete(User $user, FieldReport $fieldReport): bool
    {
        return $user->hasPermission('field_reports.delete')
            && $this->view($user, $fieldReport);
    }
}
