<?php

namespace App\Policies;

use App\Models\Catalog;
use App\Models\User;

class CatalogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['catalogs.view', 'catalogs.manage']);
    }

    public function view(User $user, Catalog $catalog): bool
    {
        return $user->hasAnyPermission(['catalogs.view', 'catalogs.manage']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermission(['catalogs.create', 'catalogs.manage']);
    }

    public function update(User $user, Catalog $catalog): bool
    {
        return $user->hasAnyPermission(['catalogs.update', 'catalogs.manage']);
    }

    public function delete(User $user, Catalog $catalog): bool
    {
        return $user->hasAnyPermission(['catalogs.delete', 'catalogs.manage']);
    }
}
