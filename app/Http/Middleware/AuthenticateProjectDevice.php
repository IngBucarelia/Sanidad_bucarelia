<?php

namespace App\Http\Middleware;

use App\Models\Device;
use App\Models\ProjectDevice;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateProjectDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $authorization = (string) $request->header('Authorization', '');

        if (! Str::startsWith($authorization, 'Bearer ')) {
            return response()->json(['message' => 'El celular no está activado.'], 401);
        }

        $token = trim(Str::after($authorization, 'Bearer '));

        if ($token === '') {
            return response()->json(['message' => 'El celular no está activado.'], 401);
        }

        $device = Device::query()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if ($device !== null) {
            if (! $device->isActive()) {
                return response()->json([
                    'message' => 'Este celular fue desactivado. La cola local se conserva.',
                ], 403);
            }

            $request->attributes->set('globalDevice', $device);

            $projectUuid = (string) ($request->route('uuid') ?: $request->input('project_uuid', ''));
            if ($projectUuid !== '') {
                $assignment = $device->projectAssignments()
                    ->active()
                    ->whereHas('project', fn ($query) => $query
                        ->where('uuid', $projectUuid)
                        ->where('status', '!=', 'archived'))
                    ->with('project')
                    ->first();

                if ($assignment === null) {
                    return response()->json([
                        'message' => 'Este proyecto no está asignado al celular.',
                    ], 403);
                }

                $request->attributes->set('projectDevice', $assignment);
            }

            return $next($request);
        }

        $assignment = ProjectDevice::query()
            ->with(['project', 'device'])
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if (
            $assignment === null
            || ! $assignment->isActive()
            || ($assignment->device !== null && ! $assignment->device->isActive())
        ) {
            return response()->json([
                'message' => 'Este celular fue desactivado. La cola local se conserva y debes activarlo nuevamente.',
            ], 403);
        }

        if ($assignment->project === null || $assignment->project->isArchived()) {
            return response()->json(['message' => 'El proyecto ya no está disponible para este celular.'], 403);
        }

        $request->attributes->set('projectDevice', $assignment);

        return $next($request);
    }
}
