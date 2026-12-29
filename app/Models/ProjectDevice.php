<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ProjectDevice extends Model
{
    protected $fillable = [
        'device_id',
        'uuid',
        'project_id',
        'installation_id',
        'name',
        'token_hash',
        'app_version',
        'activated_at',
        'last_seen_at',
        'deactivated_at',
        'deactivated_by',
    ];

    protected function casts(): array
    {
        return [
            'activated_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ProjectDevice $device): void {
            $device->uuid = blank($device->uuid) ? (string) Str::uuid() : $device->uuid;
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('deactivated_at');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function deactivatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deactivated_by');
    }

    public function records(): HasMany
    {
        return $this->hasMany(Record::class);
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }
}
