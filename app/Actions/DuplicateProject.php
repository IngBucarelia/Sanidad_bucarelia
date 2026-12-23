<?php

namespace App\Actions;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DuplicateProject
{
    public function execute(Project $project, User $user): Project
    {
        return DB::transaction(function () use ($project, $user): Project {
            $copy = Project::create([
                'name' => Str::limit('Copia de '.$project->name, 255, ''),
                'description' => $project->description,
                'icon' => $project->icon,
                'color' => $project->color,
                'status' => Project::STATUS_DRAFT,
                'start_date' => $project->start_date,
                'end_date' => $project->end_date,
                'created_by' => $user->id,
            ]);

            $memberships = [];

            foreach ($project->members()->get() as $member) {
                $memberships[$member->id] = ['role' => $member->pivot->role];
            }

            $memberships[$user->id] = ['role' => Project::ROLE_COORDINATOR];

            $copy->members()->sync($memberships);

            return $copy;
        });
    }
}
