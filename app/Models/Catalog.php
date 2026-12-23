<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Catalog extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(CatalogItem::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function screens(): HasMany
    {
        return $this->hasMany(FormScreen::class);
    }
}
