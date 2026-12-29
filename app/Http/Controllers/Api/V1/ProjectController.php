<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Project;
use App\Models\ProjectDevice;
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
        $globalDevice = $this->globalDeviceFrom($request);
        if ($globalDevice !== null) {
            $this->touchGlobalDevice($globalDevice, $request);

            $assignments = $globalDevice->projectAssignments()
                ->active()
                ->with(['project' => fn ($query) => $query
                    ->where('status', '!=', Project::STATUS_ARCHIVED)
                    ->withMax('versions as published_version', 'number')])
                ->get()
                ->filter(fn (ProjectDevice $assignment) => $assignment->project !== null);

            return response()->json([
                'data' => $assignments->map(fn (ProjectDevice $assignment): array => [
                    'uuid' => $assignment->project->uuid,
                    'name' => $assignment->project->name,
                    'description' => $assignment->project->description,
                    'role' => 'device',
                    'published_version' => $assignment->project->published_version !== null
                        ? (int) $assignment->project->published_version
                        : null,
                ])->values(),
                'meta' => ['scope' => 'installation'],
            ]);
        }

        $device = $this->deviceFrom($request);

        if ($device !== null) {
            $project = $device->project;
            $version = $project?->versions()->first();
            $this->touchDevice($device, $request);

            return response()->json(['data' => $project === null ? [] : [[
                'uuid' => $project->uuid,
                'name' => $project->name,
                'description' => $project->description,
                'role' => 'device',
                'published_version' => $version?->number,
            ]]]);
        }

        Gate::forUser($request->user())->authorize('viewAssignedApiList', Project::class);

        $projects = Project::visibleTo($request->user())
            ->where('status', '!=', Project::STATUS_ARCHIVED)
            ->withMax('versions as published_version', 'number')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $projects->map(fn (Project $project): array => [
            'uuid' => $project->uuid,
            'name' => $project->name,
            'description' => $project->description,
            'role' => 'user',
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
                    if ($this->deviceFrom($request) !== null) {
                        $option['image_url'] = route('api.device.projects.images', [
                            'uuid' => $project->uuid,
                            'version' => $version->number,
                            'image' => $option['image_id'],
                        ]);
                    }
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
        $device = $this->deviceFrom($request);

        if ($device !== null) {
            $project = $device->project;
            abort_unless(
                $project !== null
                    && $project->uuid === $uuid
                    && ! $project->isArchived(),
                404
            );
            $this->touchDevice($device, $request);

            return $project;
        }

        $project = Project::visibleTo($request->user())
            ->where('uuid', $uuid)
            ->where('status', '!=', Project::STATUS_ARCHIVED)
            ->firstOrFail();

        Gate::forUser($request->user())->authorize('viewAssignedApi', $project);

        return $project;
    }

    public function device(Request $request): JsonResponse
    {
        $globalDevice = $this->globalDeviceFrom($request);
        if ($globalDevice !== null) {
            $this->touchGlobalDevice($globalDevice, $request);

            $projects = $globalDevice->projectAssignments()
                ->active()
                ->whereHas('project', fn ($query) => $query->where('status', '!=', Project::STATUS_ARCHIVED))
                ->with('project')
                ->get()
                ->filter(fn (ProjectDevice $assignment) => $assignment->project !== null);

            return response()->json(['data' => [
                'uuid' => $globalDevice->uuid,
                'name' => $globalDevice->name,
                'project_uuids' => $projects->map(fn (ProjectDevice $assignment) => $assignment->project->uuid)->values(),
                'last_seen_at' => $globalDevice->last_seen_at?->toISOString(),
            ]]);
        }

        $device = $this->deviceFrom($request);
        abort_if($device === null, 401);
        $this->touchDevice($device, $request);

        return response()->json(['data' => [
            'uuid' => $device->uuid,
            'name' => $device->name,
            'project_uuid' => $device->project->uuid,
            'project_name' => $device->project->name,
            'last_seen_at' => $device->last_seen_at?->toISOString(),
        ]]);
    }

    public function workers(Request $request): JsonResponse
    {
        $device = $this->deviceFrom($request);
        abort_if($device === null || $device->project === null, 401);
        $this->touchDevice($device, $request);

        return response()->json(['data' => $device->project->workers()
            ->where('workers.is_active', true)
            ->wherePivot('is_active', true)
            ->orderBy('workers.name')
            ->get(['workers.document_number', 'workers.name'])
            ->map(fn ($worker): array => [
                'document_number' => $worker->document_number,
                'name' => $worker->name,
            ])
            ->values()]);
    }

    private function deviceFrom(Request $request): ?ProjectDevice
    {
        $device = $request->attributes->get('projectDevice');

        return $device instanceof ProjectDevice ? $device : null;
    }

    private function globalDeviceFrom(Request $request): ?Device
    {
        $device = $request->attributes->get('globalDevice');

        return $device instanceof Device ? $device : null;
    }

    private function touchDevice(ProjectDevice $device, Request $request): void
    {
        $device->forceFill([
            'last_seen_at' => now(),
            'app_version' => trim((string) $request->header('X-App-Version', $device->app_version)) ?: $device->app_version,
        ])->save();

        $this->touchGlobalDevice($device->device, $request);
    }

    private function touchGlobalDevice(?Device $device, Request $request): void
    {
        if ($device === null) {
            return;
        }

        $device->forceFill([
            'last_seen_at' => now(),
            'app_version' => trim((string) $request->header('X-App-Version', $device->app_version)) ?: $device->app_version,
        ])->save();
    }
}
