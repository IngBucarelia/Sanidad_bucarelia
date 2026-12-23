<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        $start = $this->screens()
            ->where('type', FormScreen::TYPE_START)
            ->first();

        if ($start !== null) {
            return $start;
        }

        $hasScreens = $this->screens()->exists();

        if ($hasScreens) {
            FormScreen::query()
                ->where('project_form_id', $this->id)
                ->increment('sort_order');
        }

        $start = $this->screens()->create([
            'type' => FormScreen::TYPE_START,
            'title' => 'Bienvenida',
            'help_text' => 'Toca «Comenzar» para iniciar el registro.',
            'is_required' => false,
            'options_display' => FormScreen::DISPLAY_TEXT_ONLY,
            'sort_order' => 0,
        ]);

        $this->unsetRelation('screens');

        return $start;
    }
}
