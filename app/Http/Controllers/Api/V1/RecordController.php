<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Record;
use App\Models\RecordPhoto;
use App\Services\RecordUploadValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecordController extends Controller
{
    public function store(Request $request, RecordUploadValidator $validator): JsonResponse
    {
        $user = $request->user();

        $base = $request->validate([
            'uuid' => ['required', 'uuid'],
            'project_uuid' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1'],
            'answers' => ['required', 'string'],
            'gps' => ['nullable', 'string'],
            'captured_at' => ['nullable', 'date'],
            'photos_meta' => ['nullable', 'string'],
        ], [], [
            'uuid' => 'UUID del registro',
            'project_uuid' => 'proyecto',
            'version' => 'versión del formulario',
            'answers' => 'respuestas',
            'gps' => 'ubicación GPS',
            'captured_at' => 'fecha de captura',
            'photos_meta' => 'metadatos de fotos',
        ]);

        $answers = $this->decodeJsonArray($base['answers'], 'answers', 'Las respuestas no tienen un formato JSON válido.');
        $gps = isset($base['gps']) && $base['gps'] !== ''
            ? $this->decodeJsonArray($base['gps'], 'gps', 'La ubicación GPS no tiene un formato JSON válido.')
            : [];
        $photosMeta = isset($base['photos_meta']) && $base['photos_meta'] !== ''
            ? $this->decodeJsonArray($base['photos_meta'], 'photos_meta', 'Los metadatos de fotos no tienen un formato JSON válido.')
            : [];

        $recordUuid = Str::lower($base['uuid']);

        // Idempotency check by UUID
        $existing = Record::query()->where('uuid', $recordUuid)->with('photos')->first();

        if ($existing !== null) {
            if ((int) $existing->user_id !== (int) $user->id) {
                return response()->json([
                    'message' => 'No tienes permiso para modificar un registro de otro usuario.',
                ], 403);
            }

            $project = Project::query()->where('id', $existing->project_id)->first();
            $savedCount = $this->storeMissingPhotos($request, $existing, $project?->uuid ?? $base['project_uuid'], $photosMeta);
            $user->forceFill(['last_synced_at' => now()])->save();

            return response()->json([
                'data' => [
                    'uuid' => $existing->uuid,
                    'status' => 'already_exists',
                    'synced_at' => $existing->synced_at->toISOString(),
                    'saved_photos_count' => $savedCount,
                    'expected_photos_count' => count($photosMeta),
                ],
            ]);
        }

        // Verify project assignment & not archived
        $project = $user->projects()
            ->where('projects.uuid', $base['project_uuid'])
            ->where('projects.status', '!=', Project::STATUS_ARCHIVED)
            ->firstOrFail();

        Gate::forUser($user)->authorize('viewAssignedApi', $project);

        // Find the EXACT published version captured by the collector (even if no longer the latest)
        $version = $project->versions()->where('number', (int) $base['version'])->first();
        if ($version === null) {
            return response()->json([
                'message' => "La versión v{$base['version']} del formulario no existe para este proyecto.",
            ], 422);
        }

        // Validate answers & photo counts against the exact version used
        $validator->validateAgainstVersion($version, $answers, $photosMeta);

        // Validate that every uploaded photo file declared in photos_meta is present and valid
        $validatedFiles = [];
        foreach ($photosMeta as $index => $meta) {
            $fileKey = (string) ($meta['file_key'] ?? '');
            $photoUuid = Str::lower((string) ($meta['uuid'] ?? ''));

            if ($photoUuid === '' || ! Str::isUuid($photoUuid)) {
                throw ValidationException::withMessages([
                    "photos_meta.{$index}" => ['Cada foto debe incluir un UUID válido.'],
                ]);
            }

            if ($fileKey === '' || ! $request->hasFile($fileKey)) {
                throw ValidationException::withMessages([
                    "photos.{$index}" => ['Falta el archivo de una de las fotos declaradas.'],
                ]);
            }

            $file = $request->file($fileKey);
            if (! $file->isValid() || ! str_starts_with((string) $file->getMimeType(), 'image/')) {
                throw ValidationException::withMessages([
                    "photos.{$index}" => ['El archivo adjunto no es una imagen válida.'],
                ]);
            }

            $validatedFiles[] = [
                'uuid' => $photoUuid,
                'screen_id' => (int) ($meta['screen_id'] ?? 0),
                'width' => isset($meta['width']) ? (int) $meta['width'] : null,
                'height' => isset($meta['height']) ? (int) $meta['height'] : null,
                'captured_at' => $meta['captured_at'] ?? null,
                'file' => $file,
            ];
        }

        $gpsFlag = in_array($gps['flag'] ?? 'missing', ['ok', 'low_accuracy', 'missing'], true)
            ? $gps['flag']
            : 'missing';

        $syncedAt = now();
        $storedPaths = [];

        try {
            $record = DB::transaction(function () use (
                $recordUuid,
                $project,
                $version,
                $user,
                $answers,
                $gps,
                $gpsFlag,
                $base,
                $syncedAt,
                $validatedFiles,
                &$storedPaths
            ): Record {
                $record = Record::query()->create([
                    'uuid' => $recordUuid,
                    'project_id' => $project->id,
                    'project_version_id' => $version->id,
                    'version_number' => $version->number,
                    'user_id' => $user->id,
                    'answers' => $answers,
                    'gps_latitude' => isset($gps['latitude']) && is_numeric($gps['latitude']) ? (float) $gps['latitude'] : null,
                    'gps_longitude' => isset($gps['longitude']) && is_numeric($gps['longitude']) ? (float) $gps['longitude'] : null,
                    'gps_accuracy' => isset($gps['accuracy']) && is_numeric($gps['accuracy']) ? (int) $gps['accuracy'] : null,
                    'gps_flag' => $gpsFlag,
                    'gps_captured_at' => ! empty($gps['captured_at']) ? $gps['captured_at'] : null,
                    'captured_at' => ! empty($base['captured_at']) ? $base['captured_at'] : $syncedAt,
                    'synced_at' => $syncedAt,
                ]);

                foreach ($validatedFiles as $item) {
                    $ext = $item['file']->guessExtension() ?: 'jpg';
                    $relativePath = "private/records/{$project->uuid}/{$record->uuid}/{$item['uuid']}.{$ext}";

                    // Store strictly on private `local` disk — never public!
                    $saved = Storage::disk('local')->putFileAs(
                        dirname($relativePath),
                        $item['file'],
                        basename($relativePath)
                    );

                    if ($saved === false) {
                        throw new \RuntimeException('No se pudo guardar una foto en el servidor.');
                    }

                    $storedPaths[] = $saved;

                    RecordPhoto::query()->create([
                        'uuid' => $item['uuid'],
                        'record_id' => $record->id,
                        'screen_id' => $item['screen_id'],
                        'path' => $saved,
                        'mime_type' => (string) ($item['file']->getMimeType() ?: 'image/jpeg'),
                        'size' => (int) ($item['file']->getSize() ?: 0),
                        'width' => $item['width'],
                        'height' => $item['height'],
                        'captured_at' => ! empty($item['captured_at']) ? $item['captured_at'] : null,
                    ]);
                }

                $user->forceFill(['last_synced_at' => $syncedAt])->save();

                return $record;
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        $savedPhotosCount = $record->photos()->count();

        return response()->json([
            'data' => [
                'uuid' => $record->uuid,
                'status' => 'created',
                'synced_at' => $record->synced_at->toISOString(),
                'saved_photos_count' => $savedPhotosCount,
                'expected_photos_count' => count($validatedFiles),
            ],
        ], 201);
    }

    public function photo(Request $request, string $uuid, string $photoUuid): StreamedResponse
    {
        $record = Record::query()->where('uuid', Str::lower($uuid))->with('project')->firstOrFail();

        Gate::forUser($request->user())->authorize('viewPhoto', $record);

        $photo = $record->photos()->where('uuid', Str::lower($photoUuid))->firstOrFail();

        abort_unless(Storage::disk('local')->exists($photo->path), 404);

        return Storage::disk('local')->response($photo->path, null, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $photosMeta
     */
    private function storeMissingPhotos(Request $request, Record $record, string $projectUuid, array $photosMeta): int
    {
        $existingPhotoUuids = $record->photos()->pluck('uuid')->map(fn ($u) => Str::lower($u))->all();

        foreach ($photosMeta as $meta) {
            $photoUuid = Str::lower((string) ($meta['uuid'] ?? ''));
            $fileKey = (string) ($meta['file_key'] ?? '');

            if ($photoUuid === '' || in_array($photoUuid, $existingPhotoUuids, true)) {
                continue;
            }

            if ($fileKey !== '' && $request->hasFile($fileKey)) {
                $file = $request->file($fileKey);
                if ($file->isValid() && str_starts_with((string) $file->getMimeType(), 'image/')) {
                    $ext = $file->guessExtension() ?: 'jpg';
                    $relativePath = "private/records/{$projectUuid}/{$record->uuid}/{$photoUuid}.{$ext}";
                    $saved = Storage::disk('local')->putFileAs(
                        dirname($relativePath),
                        $file,
                        basename($relativePath)
                    );

                    if ($saved !== false) {
                        RecordPhoto::query()->create([
                            'uuid' => $photoUuid,
                            'record_id' => $record->id,
                            'screen_id' => (int) ($meta['screen_id'] ?? 0),
                            'path' => $saved,
                            'mime_type' => (string) ($file->getMimeType() ?: 'image/jpeg'),
                            'size' => (int) ($file->getSize() ?: 0),
                            'width' => isset($meta['width']) ? (int) $meta['width'] : null,
                            'height' => isset($meta['height']) ? (int) $meta['height'] : null,
                            'captured_at' => ! empty($meta['captured_at']) ? $meta['captured_at'] : null,
                        ]);
                    }
                }
            }
        }

        return $record->photos()->count();
    }

    /**
     * @return array<mixed>
     */
    private function decodeJsonArray(string $raw, string $field, string $errorMessage): array
    {
        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([$field => [$errorMessage]]);
        }

        return $decoded;
    }
}
