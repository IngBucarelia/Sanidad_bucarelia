<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecordPhoto extends Model
{
    protected $fillable = [
        'uuid',
        'record_id',
        'screen_id',
        'path',
        'mime_type',
        'size',
        'width',
        'height',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'screen_id' => 'integer',
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'captured_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(Record::class);
    }
}
