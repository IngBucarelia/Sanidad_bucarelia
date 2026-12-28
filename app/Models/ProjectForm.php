<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ProjectForm extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_id',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function screens(): HasMany
    {
        return $this->hasMany(FormScreen::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function ensureStartScreen(): FormScreen
    {
        return $this->ensureRequiredScreens()['start'];
    }

    public function ensureWorkerDocumentScreen(): FormScreen
    {
        return $this->ensureRequiredScreens()['worker'];
    }

    /**
     * @return array{start: FormScreen, worker: FormScreen}
     */
    public function ensureRequiredScreens(): array
    {
        return DB::transaction(function (): array {
            $mainScreens = FormScreen::query()
                ->where('project_form_id', $this->id)
                ->whereNull('branch_owner_screen_id')
                ->whereNull('branch_option_id')
                ->whereNull('branch_catalog_item_id')
                ->lockForUpdate()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            $start = $mainScreens->firstWhere('type', FormScreen::TYPE_START)
                ?? $this->screens()->create([
                    'type' => FormScreen::TYPE_START,
                    'title' => 'Bienvenida',
                    'help_text' => 'Toca «Comenzar» para iniciar el registro.',
                    'is_required' => false,
                    'options_display' => FormScreen::DISPLAY_TEXT_ONLY,
                    'sort_order' => 0,
                ]);

            $worker = $mainScreens->firstWhere('type', FormScreen::TYPE_WORKER_DOCUMENT)
                ?? $this->screens()->create([
                    'type' => FormScreen::TYPE_WORKER_DOCUMENT,
                    'title' => 'Cédula del trabajador',
                    'help_text' => 'Escribe la cédula y confirma el nombre antes de continuar.',
                    'is_required' => true,
                    'options_display' => FormScreen::DISPLAY_TEXT_ONLY,
                    'sort_order' => 1,
                ]);

            $start->forceFill([
                'branch_owner_screen_id' => null,
                'branch_option_id' => null,
                'branch_catalog_item_id' => null,
                'is_required' => false,
                'is_return_point' => false,
                'sort_order' => 0,
            ])->save();
            $worker->forceFill([
                'branch_owner_screen_id' => null,
                'branch_option_id' => null,
                'branch_catalog_item_id' => null,
                'is_required' => true,
                'is_return_point' => false,
                'sort_order' => 1,
            ])->save();
            $start->forceFill(['next_screen_id' => $worker->id])->save();

            $this->collapseLegacyIdentityScreens($start, $worker);

            $remaining = FormScreen::query()
                ->where('project_form_id', $this->id)
                ->whereNull('branch_owner_screen_id')
                ->whereNull('branch_option_id')
                ->whereNull('branch_catalog_item_id')
                ->whereNotIn('id', [$start->id, $worker->id])
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            foreach ($remaining as $index => $screen) {
                $screen->update(['sort_order' => $index + 2]);
            }

            $this->unsetRelation('screens');

            return ['start' => $start->fresh(), 'worker' => $worker->fresh()];
        });
    }

    private function collapseLegacyIdentityScreens(FormScreen $start, FormScreen $worker): void
    {
        $duplicates = FormScreen::query()
            ->where('project_form_id', $this->id)
            ->whereNotIn('id', [$start->id, $worker->id])
            ->whereNotNull('source_guid')
            ->orderBy('sort_order')
            ->get()
            ->groupBy(fn (FormScreen $screen): string => $this->identityScreenRole($screen->title));

        $orderedRoles = [
            'start' => $start,
            'worker_document' => $worker,
        ];

        foreach ($orderedRoles as $role => $replacement) {
            foreach ($duplicates->get($role, collect()) as $duplicate) {
                if ($role === 'start') {
                    $worker->forceFill(['next_screen_id' => $duplicate->next_screen_id])->save();
                } else {
                    $worker->forceFill(['next_screen_id' => $duplicate->next_screen_id])->save();
                }

                FormScreen::query()
                    ->where('project_form_id', $this->id)
                    ->where('next_screen_id', $duplicate->id)
                    ->update(['next_screen_id' => $replacement->id]);
                FormScreenOption::query()
                    ->whereIn('form_screen_id', function ($query): void {
                        $query->select('id')
                            ->from('form_screens')
                            ->where('project_form_id', $this->id);
                    })
                    ->where('target_screen_id', $duplicate->id)
                    ->update(['target_screen_id' => $replacement->id]);
                FormScreenButton::query()
                    ->whereIn('form_screen_id', function ($query): void {
                        $query->select('id')
                            ->from('form_screens')
                            ->where('project_form_id', $this->id);
                    })
                    ->where('target_screen_id', $duplicate->id)
                    ->update(['target_screen_id' => $replacement->id]);

                $duplicate->delete();
            }
        }

        $start->forceFill(['next_screen_id' => $worker->id])->save();
    }

    private function identityScreenRole(string $title): string
    {
        $normalized = (string) preg_replace(
            '/[^a-z0-9]+/',
            '',
            mb_strtolower(str_replace(
                ['á', 'é', 'í', 'ó', 'ú', 'ñ'],
                ['a', 'e', 'i', 'o', 'u', 'n'],
                trim($title)
            ))
        );

        if ($normalized === 'inicio') {
            return 'start';
        }

        if ($normalized === 'trabajador') {
            return 'worker_document';
        }

        return '';
    }
}
