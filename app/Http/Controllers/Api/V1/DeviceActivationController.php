<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\DeviceActivation;
use App\Models\ProjectDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeviceActivationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:12'],
            'installation_id' => ['required', 'uuid'],
            'device_name' => ['required', 'string', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:50'],
        ]);

        $code = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($data['code'])) ?? '');
        $plainToken = Str::random(48);
        $devicePayload = null;
        $projectPayload = null;
        $projectsPayload = [];
        $failureMessage = null;

        DB::transaction(function () use (
            $code,
            $data,
            $plainToken,
            &$devicePayload,
            &$projectPayload,
            &$projectsPayload,
            &$failureMessage
        ): void {
            $activation = DeviceActivation::query()
                ->with(['project', 'projects' => fn ($query) => $query
                    ->where('status', '!=', 'archived')
                    ->orderBy('name')])
                ->where('code', $code)
                ->lockForUpdate()
                ->first();

            if ($activation === null) {
                $failureMessage = 'El código no es válido. Verifica las letras y los números.';

                return;
            }

            if (! $activation->isAvailable()) {
                $activation->increment('attempts');
                $failureMessage = 'El código venció, fue revocado, ya se usó o agotó sus intentos.';

                return;
            }

            $projects = $activation->projects;
            if ($projects->isEmpty() && $activation->project !== null) {
                $projects = collect([$activation->project]);
            }
            $projects = $projects->filter(
                fn ($project) => ! $project->isArchived() && $project->versions()->exists()
            )->values();

            if ($projects->isEmpty()) {
                $activation->increment('attempts');
                $failureMessage = 'Los proyectos seleccionados ya no están publicados o disponibles.';

                return;
            }

            $globalDevice = Device::query()->firstOrNew([
                'installation_id' => (string) $data['installation_id'],
            ]);
            $globalDevice->fill([
                'name' => trim($data['device_name']),
                'token_hash' => hash('sha256', $plainToken),
                'app_version' => $data['app_version'] ?? null,
                'activated_at' => $globalDevice->exists ? $globalDevice->activated_at : now(),
                'last_seen_at' => now(),
                'deactivated_at' => null,
                'deactivated_by' => null,
            ]);
            $globalDevice->uuid = $globalDevice->exists ? $globalDevice->uuid : (string) Str::uuid();
            $globalDevice->save();

            foreach ($projects as $project) {
                $device = ProjectDevice::query()->firstOrNew([
                    'project_id' => $project->id,
                    'device_id' => $globalDevice->id,
                ]);
                $device->fill([
                    'device_id' => $globalDevice->id,
                    'installation_id' => (string) $data['installation_id'],
                    'name' => trim($data['device_name']),
                    'token_hash' => hash('sha256', $plainToken.'|'.$project->uuid),
                    'app_version' => $data['app_version'] ?? null,
                    'activated_at' => now(),
                    'last_seen_at' => now(),
                    'deactivated_at' => null,
                    'deactivated_by' => null,
                ]);
                $device->uuid = $device->exists ? $device->uuid : (string) Str::uuid();
                $device->save();

                $projectsPayload[] = [
                    'uuid' => $project->uuid,
                    'name' => $project->name,
                    'description' => $project->description,
                ];
            }

            $activation->forceFill([
                'uses' => $activation->uses + 1,
                'consumed_at' => $activation->uses + 1 >= $activation->max_uses ? now() : null,
            ])->save();

            $devicePayload = [
                'uuid' => $globalDevice->uuid,
                'name' => $globalDevice->name,
                'installation_id' => $globalDevice->installation_id,
                'activated_at' => $globalDevice->activated_at->toISOString(),
            ];
            $projectPayload = $projectsPayload[0] ?? null;
        });

        if ($failureMessage !== null) {
            throw ValidationException::withMessages(['code' => $failureMessage]);
        }

        return response()->json([
            'token_type' => 'Bearer',
            'token' => $plainToken,
            'device' => $devicePayload,
            'project' => $projectPayload,
            'projects' => $projectsPayload,
        ], 201)->header('Cache-Control', 'no-store');
    }
}
