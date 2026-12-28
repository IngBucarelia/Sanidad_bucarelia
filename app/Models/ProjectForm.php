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
}
