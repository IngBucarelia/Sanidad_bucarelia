<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class FormScreenOption extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'form_screen_id',
        'target_screen_id',
        'source_guid',
        'source_type',
        'label',
        'icon',
        'image_path',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'target_screen_id' => 'integer',
        ];
    }

    public function screen(): BelongsTo
    {
        return $this->belongsTo(FormScreen::class, 'form_screen_id');
    }

    public function branchScreens(): HasMany
    {
        return $this->hasMany(FormScreen::class, 'branch_option_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(FormScreen::class, 'target_screen_id');
    }

    public function imageUrl(): ?string
    {
        if (blank($this->image_path)) {
            return null;
        }

        return Storage::disk('public')->url($this->image_path);
    }
}
