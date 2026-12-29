<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('users.view');
    }

    public function view(User $user, User $target): bool
    {
        return $user->hasPermission('users.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('users.create');
    }

    public function update(User $user, User $target): bool
    {
        return $this->canManage($user, $target, 'users.update');
    }

    public function assignRole(User $user): bool
    {
        return $user->hasPermission('users.assign_roles');
    }

    public function toggleActive(User $user, User $target): bool
    {
        return $this->canManage($user, $target, 'users.toggle_active') && ! $user->is($target);
    }

    public function delete(User $user, User $target): bool
    {
        return $this->canManage($user, $target, 'users.delete') && ! $user->is($target);
    }

    public function restore(User $user, User $target): bool
    {
        return $this->canManage($user, $target, 'users.restore');
    }

    private function canManage(User $user, User $target, string $permission): bool
    {
        return $user->hasPermission($permission)
            && ($user->isAdmin() || ! $target->isAdmin());
    }
}
