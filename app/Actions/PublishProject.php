<?php

namespace App\Actions;

use App\Exceptions\PublicationImageException;
use App\Models\FormScreen;
use App\Models\Project;
use App\Models\ProjectVersion;
use App\Models\User;
use App\Support\FormFlow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PublishProject
{
    public function execute(Project $project, User $author): ProjectVersion
    {
        $files = [];

        try {
            return DB::transaction(function () use ($project, $author, &$files): ProjectVersion {
                $project = Project::query()->lockForUpdate()->findOrFail($project->id);

                if ($project->isArchived()) {
                    throw ValidationException::withMessages(['publication' => 'Restaura el proyecto antes de publicarlo.']);
                }

                $form = $project->form;
                if ($form === null) {
                    throw ValidationException::withMessages(['publication' => 'El proyecto aún no tiene un formulario.']);
                }

                $flow = app(FormFlow::class)->build($form);
                $screens = $flow['definition']['screens'];
                $starts = array_values(array_filter($screens, fn (array $screen): bool => $screen['type'] === FormScreen::TYPE_START));
                $workers = array_values(array_filter($screens, fn (array $screen): bool => $screen['type'] === FormScreen::TYPE_WORKER_DOCUMENT));
                $main = array_values(array_filter($screens, fn (array $screen): bool => $screen['flowId'] === 'main'));

                if (
                    count($starts) !== 1
                    || count($workers) !== 1
                    || ($main[0]['id'] ?? null) !== ($starts[0]['id'] ?? null)
                    || ($main[1]['id'] ?? null) !== ($workers[0]['id'] ?? null)
                ) {
                    throw ValidationException::withMessages(['publication' => 'El flujo debe comenzar con una pantalla de inicio y la pantalla fija de cédula.']);
                }

                if ($flow['issues'] !== []) {
                    throw ValidationException::withMessages(['publication' => array_column($flow['issues'], 'message')]);
                }

                $images = [];
                $definition = $flow['definition'];
                foreach ($definition['screens'] as &$screen) {
                    foreach ($screen['options'] as &$option) {
                        if ($option['image_url'] === null) {
                            continue;
                        }
                        $optionId = (int) substr($option['key'], strlen('option:'));
                        $source = $flow['image_paths'][$optionId] ?? null;
                        if ($source === null) {
                            throw new PublicationImageException('No se encontró una imagen del borrador.');
                        }
                        $stream = Storage::disk('public')->readStream($source);
                        if (! is_resource($stream)) {
                            throw new PublicationImageException('No se pudo leer una imagen del borrador.');
                        }
                        $path = 'published-images/'.Str::uuid();
                        $files[] = $path;
                        try {
                            if (! Storage::disk('local')->put($path, $stream)) {
                                throw new PublicationImageException('No se pudo guardar una imagen publicada.');
                            }
                        } finally {
                            fclose($stream);
                        }
                        $images[(string) $optionId] = $path;
                        $option['image_url'] = null;
                        $option['image_id'] = $optionId;
                    }
                    unset($option);
                }
                unset($screen);

                return $project->versions()->create([
                    'number' => ((int) $project->versions()->max('number')) + 1,
                    'published_by' => $author->id,
                    'definition' => $definition,
                    'images' => $images,
                    'created_at' => now(),
                ]);
            });
        } catch (Throwable $e) {
            foreach ($files as $file) {
                if (! Storage::disk('local')->delete($file)) {
                    report(new RuntimeException('No se pudo limpiar una imagen de una publicación fallida: '.$file));
                }
            }
            throw $e;
        }
    }
}
