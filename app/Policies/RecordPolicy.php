<?php

namespace App\Policies;

use App\Models\Record;
use App\Models\User;

class RecordPolicy
{
    public function view(User $user, Record $record): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ((int) $record->user_id === (int) $user->id) {
            return true;
        }

        $project = $record->project;

        return $project !== null
            && $user->hasPermission('records.view')
            && $project->isVisibleTo($user);
    }

    public function viewPhoto(User $user, Record $record): bool
    {
        return $this->view($user, $record);
    }
}
