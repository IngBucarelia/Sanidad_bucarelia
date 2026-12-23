<?php

namespace App\Livewire;

use App\Models\Project;
use App\Models\Record;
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

        $canViewRecords = false;
        $recordStats = [
            'today' => 0,
            'week' => 0,
            'total' => 0,
        ];
        $recordsByProject = collect();

        if ($user instanceof User && $user->can('viewAny', Project::class)) {
            $canViewProjects = true;
            $projectCounts = [
                'total' => Project::visibleTo($user)->count(),
                'active' => Project::visibleTo($user)->where('status', Project::STATUS_ACTIVE)->count(),
                'draft' => Project::visibleTo($user)->where('status', Project::STATUS_DRAFT)->count(),
                'archived' => Project::visibleTo($user)->where('status', Project::STATUS_ARCHIVED)->count(),
            ];
        }

        if ($user instanceof User && $user->hasPermission('records.view')) {
            $canViewRecords = true;
            $visibleProjectIds = Project::visibleTo($user)->pluck('id');

            $baseQuery = Record::query()->whereIn('project_id', $visibleProjectIds);

            $recordStats = [
                'today' => (clone $baseQuery)->whereDate('captured_at', now()->toDateString())->count(),
                'week' => (clone $baseQuery)->where('captured_at', '>=', now()->startOfWeek())->count(),
                'total' => (clone $baseQuery)->count(),
            ];

            $recordsByProject = Project::visibleTo($user)
                ->withCount('records')
                ->orderByDesc('records_count')
                ->orderBy('name')
                ->limit(10)
                ->get(['id', 'name', 'icon', 'color']);
        }

        return view('livewire.dashboard', [
            'greeting' => $greeting,
            'firstName' => $firstName !== '' ? $firstName : 'bienvenido',
            'formattedDate' => Str::ucfirst($now->translatedFormat('l, j \d\e F \d\e Y')),
            'projectCounts' => $projectCounts,
            'canViewProjects' => $canViewProjects,
            'canViewRecords' => $canViewRecords,
            'recordStats' => $recordStats,
            'recordsByProject' => $recordsByProject,
        ]);
    }
}
