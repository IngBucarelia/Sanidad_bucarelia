<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('viewAssignedApiList', Project::class);

        $projects = $request->user()->projects()
            ->where('projects.status', '!=', Project::STATUS_ARCHIVED)
            ->withMax('versions as published_version', 'number')
            ->orderBy('projects.name')
            ->get();

        return response()->json(['data' => $projects->map(fn (Project $project): array => [
            'uuid' => $project->uuid,
            'name' => $project->name,
            'description' => $project->description,
            'role' => $project->pivot->role,
            'published_version' => $project->published_version !== null ? (int) $project->published_version : null,
        ])]);
    }

    public function published(Request $request, string $uuid): JsonResponse
    {
        $project = $this->assignedProject($request, $uuid);
        $version = $project->versions()->firstOrFail();
        $definition = $version->definition;

        foreach ($definition['screens'] as &$screen) {
            foreach ($screen['options'] as &$option) {
                if (isset($option['image_id'])) {
                    $option['image_url'] = route('api.projects.images', [
                        'uuid' => $project->uuid,
                        'version' => $version->number,
                        'image' => $option['image_id'],
                    ]);
                }
            }
            unset($option);
        }
        unset($screen);

        return response()->json(['data' => [
            'project_uuid' => $project->uuid,
            'version' => $version->number,
            'published_at' => $version->created_at->toISOString(),
            'definition' => $definition,
        ]]);
    }

    public function image(Request $request, string $uuid, int $version, int $image): StreamedResponse
    {
        $project = $this->assignedProject($request, $uuid);
        $publication = $project->versions()->where('number', $version)->firstOrFail();
        $path = $publication->images[(string) $image] ?? null;
        abort_if($path === null, 404);
        if (! Storage::disk('local')->exists($path)) {
            throw new RuntimeException('No se encuentra una imagen publicada: '.$path);
        }

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store']);
    }

    private function assignedProject(Request $request, string $uuid): Project
    {
        $project = $request->user()->projects()
            ->where('projects.uuid', $uuid)
            ->where('projects.status', '!=', Project::STATUS_ARCHIVED)
            ->firstOrFail();

        Gate::forUser($request->user())->authorize('viewAssignedApi', $project);

        return $project;
    }
}
