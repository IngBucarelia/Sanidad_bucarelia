<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class DeviceActivation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'project_id',
        'created_by',
        'code',
        'attempts',
        'max_attempts',
        'uses',
        'max_uses',
        'expires_at',
        'consumed_at',
        'revoked_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'uses' => 'integer',
            'max_uses' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'device_activation_project')
            ->withTimestamps();
    }

    public function isAvailable(): bool
    {
        return $this->consumed_at === null
            && $this->revoked_at === null
            && $this->attempts < $this->max_attempts
            && $this->uses < $this->max_uses
            && $this->expires_at->isFuture();
    }
}
