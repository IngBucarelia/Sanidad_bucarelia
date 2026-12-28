<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormScreenButton extends Model
{
    protected $fillable = [
        'form_screen_id',
        'target_screen_id',
        'label',
        'color',
        'source_guid',
        'source_type',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'target_screen_id' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function screen(): BelongsTo
    {
        return $this->belongsTo(FormScreen::class, 'form_screen_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(FormScreen::class, 'target_screen_id');
    }
}
