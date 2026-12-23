<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'catalog_id',
        'label',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(Catalog::class);
    }

    public function branchScreens(): HasMany
    {
        return $this->hasMany(FormScreen::class, 'branch_catalog_item_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
