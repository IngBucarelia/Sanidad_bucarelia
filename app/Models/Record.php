<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Record extends Model
{
    protected $fillable = [
        'uuid',
        'project_id',
        'project_version_id',
        'version_number',
        'user_id',
        'answers',
        'gps_latitude',
        'gps_longitude',
        'gps_accuracy',
        'gps_flag',
        'gps_captured_at',
        'captured_at',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'version_number' => 'integer',
            'gps_latitude' => 'float',
            'gps_longitude' => 'float',
            'gps_accuracy' => 'integer',
            'gps_captured_at' => 'datetime',
            'captured_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function projectVersion(): BelongsTo
    {
        return $this->belongsTo(ProjectVersion::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function photos(): HasMany
    {
        return $this->hasMany(RecordPhoto::class);
    }
}
