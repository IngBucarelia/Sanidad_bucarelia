<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Project extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    /**
     * @var array<string, string>
     */
    public const STATUS_OPTIONS = [
        self::STATUS_DRAFT => 'Borrador',
        self::STATUS_ACTIVE => 'Activo',
        self::STATUS_ARCHIVED => 'Archivado',
    ];

    /**
     * @var array<string, string>
     */
    public const ICON_OPTIONS = [
        'folder' => 'Carpeta',
        'clipboard' => 'Registro',
        'leaf' => 'Especie',
        'flask' => 'Laboratorio',
        'map' => 'Territorio',
        'users' => 'Comunidad',
        'shield' => 'Prevención',
        'heart' => 'Salud',
    ];

    /**
     * @var array<string, string>
     */
    public const COLOR_OPTIONS = [
        '#1F5C33' => 'Verde bosque',
        '#2E7D46' => 'Verde campo',
        '#0F766E' => 'Turquesa',
        '#1D4ED8' => 'Azul',
        '#6D28D9' => 'Morado',
        '#8B2E25' => 'Rojo',
        '#B45309' => 'Ámbar',
        '#334155' => 'Gris azulado',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'name',
        'description',
        'icon',
        'color',
        'status',
        'start_date',
        'end_date',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Project $project): void {
            if (blank($project->uuid)) {
                $project->uuid = (string) Str::uuid();
            }

            if (blank($project->icon)) {
                $project->icon = 'folder';
            }

            if (blank($project->color)) {
                $project->color = '#1F5C33';
            }

            if (blank($project->status)) {
                $project->status = self::STATUS_DRAFT;
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function form(): HasOne
    {
        return $this->hasOne(ProjectForm::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ProjectVersion::class)->orderByDesc('number');
    }

    public function records(): HasMany
    {
        return $this->hasMany(Record::class);
    }

    public function fieldReports(): HasMany
    {
        return $this->hasMany(FieldReport::class)->orderBy('name');
    }

    public function workers(): HasMany
    {
        return $this->hasMany(ProjectWorker::class)->orderBy('name');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(ProjectDevice::class)->orderByDesc('last_seen_at')->orderBy('name');
    }

    public function deviceActivations(): HasMany
    {
        return $this->hasMany(DeviceActivation::class)->orderByDesc('id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasPermission('projects.view')) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }

    public function isVisibleTo(User $user): bool
    {
        return $user->hasPermission('projects.view');
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }

    public function colorHex(): string
    {
        $color = (string) $this->color;

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1
            ? strtoupper($color)
            : '#1F5C33';
    }
}
