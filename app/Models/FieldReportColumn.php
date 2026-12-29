<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldReportColumn extends Model
{
    protected $fillable = [
        'field_report_id',
        'label',
        'screen_ids',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'screen_ids' => 'array',
            'sort_order' => 'integer',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(FieldReport::class, 'field_report_id');
    }
}
