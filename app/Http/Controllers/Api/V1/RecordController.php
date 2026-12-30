<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectDevice;
use App\Models\Record;
use App\Models\RecordPhoto;
use App\Services\RecordUploadValidator;
use Carbon\CarbonImmutable;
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
        $device = $request->attributes->get('projectDevice');
        $device = $device instanceof ProjectDevice ? $device : null;

        $base = $request->validate([
            'uuid' => ['required', 'uuid'],
            'project_uuid' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1'],
            'answers' => ['required', 'string'],
            'gps' => ['nullable', 'string'],
            'captured_at' => ['nullable', 'date'],
            'photos_meta' => ['nullable', 'string'],
            'worker_document' => [$device !== null ? 'required' : 'nullable', 'string', 'max:50'],
            'worker_name' => [$device !== null ? 'required' : 'nullable', 'string', 'max:255'],
            'app_version' => ['nullable', 'string', 'max:50'],
            'flow_path' => ['nullable', 'string'],
        ], [], [
            'uuid' => 'UUID del registro',
            'project_uuid' => 'proyecto',
            'version' => 'versión del formulario',
            'answers' => 'respuestas',
            'gps' => 'ubicación GPS',
            'captured_at' => 'fecha de captura',
            'photos_meta' => 'metadatos de fotos',
            'worker_document' => 'cédula del trabajador',
            'worker_name' => 'nombre del trabajador',
            'app_version' => 'versión de la app',
            'flow_path' => 'recorrido del formulario',
        ]);

        $answers = $this->decodeJsonArray($base['answers'], 'answers', 'Las respuestas no tienen un formato JSON válido.');
        $gps = isset($base['gps']) && $base['gps'] !== ''
            ? $this->decodeJsonArray($base['gps'], 'gps', 'La ubicación GPS no tiene un formato JSON válido.')
            : [];
        $gps = $this->normalizeGps($gps);
        $photosMeta = isset($base['photos_meta']) && $base['photos_meta'] !== ''
            ? $this->decodeJsonArray($base['photos_meta'], 'photos_meta', 'Los metadatos de fotos no tienen un formato JSON válido.')
            : [];
        $flowPath = isset($base['flow_path']) && $base['flow_path'] !== ''
            ? $this->decodeJsonArray($base['flow_path'], 'flow_path', 'El recorrido del formulario no tiene un formato JSON válido.')
            : [];
        $capturedAt = $this->normalizeDateTime($base['captured_at'] ?? null, 'captured_at');

        $recordUuid = Str::lower($base['uuid']);

        // Idempotency check by UUID
        $existing = Record::query()->where('uuid', $recordUuid)->with('photos')->first();

        if ($existing !== null) {
            $belongsToSender = $device !== null
                ? (int) $existing->project_device_id === (int) $device->id
                : $user !== null && (int) $existing->user_id === (int) $user->id;

            if (! $belongsToSender) {
                return response()->json([
                    'message' => 'No tienes permiso para modificar un registro de otro remitente.',
                ], 403);
            }

            if (
                ($existing->gps_latitude === null || $existing->gps_longitude === null)
                && $gps['latitude'] !== null
                && $gps['longitude'] !== null
            ) {
                $existing->forceFill([
                    'gps_latitude' => $gps['latitude'],
                    'gps_longitude' => $gps['longitude'],
                    'gps_accuracy' => $gps['accuracy'],
                    'gps_flag' => $gps['flag'],
                    'gps_captured_at' => $gps['captured_at'],
                ])->save();
            }

            $project = Project::query()->where('id', $existing->project_id)->first();
            $savedCount = $this->storeMissingPhotos($request, $existing, $project?->uuid ?? $base['project_uuid'], $photosMeta);
            if ($user !== null) {
                $user->forceFill(['last_synced_at' => now()])->save();
            }
            if ($device !== null) {
                $device->forceFill(['last_seen_at' => now(), 'app_version' => $base['app_version'] ?? $device->app_version])->save();
            }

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
        if ($device !== null) {
            $project = $device->project;
            abort_unless(
                $project !== null
                    && $project->uuid === $base['project_uuid']
                    && ! $project->isArchived(),
                403
            );
        } else {
            abort_if($user === null, 401);
            $project = Project::visibleTo($user)
                ->where('uuid', $base['project_uuid'])
                ->where('status', '!=', Project::STATUS_ARCHIVED)
                ->firstOrFail();

            Gate::forUser($user)->authorize('viewAssignedApi', $project);
        }

        // Find the EXACT published version captured by the collector (even if no longer the latest)
        $version = $project->versions()->where('number', (int) $base['version'])->first();
        if ($version === null) {
            return response()->json([
                'message' => "La versión v{$base['version']} del formulario no existe para este proyecto.",
            ], 422);
        }

        // Validate answers & photo counts against the exact version used
        $validator->validateAgainstVersion($version, $answers, $photosMeta, $flowPath);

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
                'captured_at' => $this->normalizeDateTime(
                    $meta['captured_at'] ?? null,
                    "photos_meta.{$index}.captured_at",
                ),
                'file' => $file,
            ];
        }

        $worker = null;
        $needsReview = false;
        $workerDocument = trim((string) ($base['worker_document'] ?? ''));
        $workerName = trim((string) ($base['worker_name'] ?? ''));

        if ($device !== null) {
            $worker = $project->workers()
                ->where('workers.document_number', $workerDocument)
                ->where('workers.is_active', true)
                ->wherePivot('is_active', true)
                ->first();

            if ($worker === null) {
                $needsReview = true;
            } else {
                $workerName = $worker->name;
            }
        }

        $syncedAt = now();
        $storedPaths = [];

        try {
            $record = DB::transaction(function () use (
                $recordUuid,
                $project,
                $version,
                $user,
                $device,
                $workerDocument,
                $workerName,
                $needsReview,
                $answers,
                $gps,
                $base,
                $syncedAt,
                $capturedAt,
                $validatedFiles,
                &$storedPaths
            ): Record {
                $record = Record::query()->create([
                    'uuid' => $recordUuid,
                    'project_id' => $project->id,
                    'project_version_id' => $version->id,
                    'version_number' => $version->number,
                    'user_id' => $user?->id,
                    'project_device_id' => $device?->id,
                    'worker_document' => $workerDocument !== '' ? $workerDocument : null,
                    'worker_name' => $workerName !== '' ? $workerName : null,
                    'app_version' => $base['app_version'] ?? null,
                    'needs_review' => $needsReview,
                    'answers' => $answers,
                    'gps_latitude' => $gps['latitude'],
                    'gps_longitude' => $gps['longitude'],
                    'gps_accuracy' => $gps['accuracy'],
                    'gps_flag' => $gps['flag'],
                    'gps_captured_at' => $gps['captured_at'],
                    'captured_at' => $capturedAt ?? $syncedAt,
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
                        'captured_at' => $item['captured_at'],
                    ]);
                }

                if ($user !== null) {
                    $user->forceFill(['last_synced_at' => $syncedAt])->save();
                }
                if ($device !== null) {
                    $device->forceFill([
                        'last_seen_at' => $syncedAt,
                        'app_version' => $base['app_version'] ?? $device->app_version,
                    ])->save();
                }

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
                'needs_review' => $record->needs_review,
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
                            'captured_at' => $this->normalizeDateTime(
                                $meta['captured_at'] ?? null,
                                'photos_meta.captured_at',
                            ),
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

    /**
     * @param  array<mixed>  $raw
     * @return array{latitude: ?float, longitude: ?float, accuracy: ?int, flag: string, captured_at: mixed}
     */
    private function normalizeGps(array $raw): array
    {
        $coordinates = is_array($raw['coords'] ?? null) ? $raw['coords'] : [];
        $latitude = $this->normalizeCoordinate(
            $raw['latitude'] ?? $raw['lat'] ?? $coordinates['latitude'] ?? $coordinates['lat'] ?? null,
            -90,
            90
        );
        $longitude = $this->normalizeCoordinate(
            $raw['longitude'] ?? $raw['lng'] ?? $coordinates['longitude'] ?? $coordinates['lng'] ?? null,
            -180,
            180
        );
        $hasCoordinates = $latitude !== null && $longitude !== null;
        $accuracy = is_numeric($raw['accuracy'] ?? null)
            ? max(0, (int) $raw['accuracy'])
            : null;
        $flag = in_array($raw['flag'] ?? '', ['ok', 'low_accuracy'], true)
            ? $raw['flag']
            : 'missing';

        if (! $hasCoordinates) {
            $latitude = null;
            $longitude = null;
            $accuracy = null;
            $flag = 'missing';
        } elseif ($flag === 'missing') {
            $flag = $accuracy !== null && $accuracy <= 50 ? 'ok' : 'low_accuracy';
        }

        return [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
            'flag' => $flag,
            'captured_at' => $hasCoordinates
                ? $this->normalizeDateTime($raw['captured_at'] ?? null, 'gps.captured_at')
                : null,
        ];
    }

    private function normalizeDateTime(mixed $value, string $field): ?CarbonImmutable
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)
                ->setTimezone((string) config('app.timezone'));
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                $field => ['La fecha no tiene un formato válido.'],
            ]);
        }
    }

    private function normalizeCoordinate(mixed $value, float $minimum, float $maximum): ?float
    {
        if (! is_numeric($value)) {
            return null;
        }

        $coordinate = (float) $value;

        return is_finite($coordinate) && $coordinate >= $minimum && $coordinate <= $maximum
            ? $coordinate
            : null;
    }
}
