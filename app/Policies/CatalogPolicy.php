<?php

namespace App\Policies;

use App\Models\Catalog;
use App\Models\User;

class CatalogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('catalogs.manage');
    }

    public function view(User $user, Catalog $catalog): bool
    {
        return $user->hasPermission('catalogs.manage');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('catalogs.manage');
    }

    public function update(User $user, Catalog $catalog): bool
    {
        return $user->hasPermission('catalogs.manage');
    }

    public function delete(User $user, Catalog $catalog): bool
    {
        return $user->hasPermission('catalogs.manage');
    }
}
