<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectVersion extends Model
{
    public $timestamps = false;

    protected $fillable = ['project_id', 'number', 'published_by', 'definition', 'images', 'created_at'];

    protected function casts(): array
    {
        return ['definition' => 'array', 'images' => 'array', 'created_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by')->withTrashed();
    }
}
