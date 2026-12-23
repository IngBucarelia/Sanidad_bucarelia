<?php

namespace App\Livewire;

use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Panel'])]
class Dashboard extends Component
{
    public function render(): View
    {
        $now = now()->locale('es');

        $greeting = match (true) {
            $now->hour < 12 => 'Buenos días',
            $now->hour < 19 => 'Buenas tardes',
            default => 'Buenas noches',
        };

        $user = auth()->user();
        $firstName = $user
            ? (string) Str::of($user->name)->trim()->explode(' ')->filter()->first()
            : '';

        $projectCounts = [
            'total' => 0,
            'active' => 0,
            'draft' => 0,
            'archived' => 0,
        ];
        $canViewProjects = false;

        if ($user instanceof User && $user->can('viewAny', Project::class)) {
            $canViewProjects = true;
            $projectCounts = [
                'total' => Project::visibleTo($user)->count(),
                'active' => Project::visibleTo($user)->where('status', Project::STATUS_ACTIVE)->count(),
                'draft' => Project::visibleTo($user)->where('status', Project::STATUS_DRAFT)->count(),
                'archived' => Project::visibleTo($user)->where('status', Project::STATUS_ARCHIVED)->count(),
            ];
        }

        return view('livewire.dashboard', [
            'greeting' => $greeting,
            'firstName' => $firstName !== '' ? $firstName : 'bienvenido',
            'formattedDate' => Str::ucfirst($now->translatedFormat('l, j \d\e F \d\e Y')),
            'projectCounts' => $projectCounts,
            'canViewProjects' => $canViewProjects,
        ]);
    }
}
