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
        $failureMessage = null;

        DB::transaction(function () use ($code, $data, $plainToken, &$devicePayload, &$projectPayload, &$failureMessage): void {
            $activation = DeviceActivation::query()
                ->with('project')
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

            $project = $activation->project;
            if ($project === null || $project->isArchived() || ! $project->versions()->exists()) {
                $activation->increment('attempts');
                $failureMessage = 'El proyecto ya no está publicado o no está disponible.';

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

            $activation->forceFill([
                'attempts' => $activation->attempts + 1,
                'consumed_at' => now(),
            ])->save();

            $devicePayload = [
                'uuid' => $globalDevice->uuid,
                'name' => $globalDevice->name,
                'installation_id' => $globalDevice->installation_id,
                'activated_at' => $globalDevice->activated_at->toISOString(),
            ];
            $projectPayload = [
                'uuid' => $project->uuid,
                'name' => $project->name,
                'description' => $project->description,
            ];
        });

        if ($failureMessage !== null) {
            throw ValidationException::withMessages(['code' => $failureMessage]);
        }

        return response()->json([
            'token_type' => 'Bearer',
            'token' => $plainToken,
            'device' => $devicePayload,
            'project' => $projectPayload,
        ], 201)->header('Cache-Control', 'no-store');
    }
}
