<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function view(User $user, User $target): bool
    {
        return $this->isAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user);
    }

    public function update(User $user, User $target): bool
    {
        return $this->isAdmin($user);
    }

    public function toggleActive(User $user, User $target): bool
    {
        return $this->isAdmin($user) && ! $user->is($target);
    }

    public function delete(User $user, User $target): bool
    {
        return $this->isAdmin($user) && ! $user->is($target);
    }

    public function restore(User $user, User $target): bool
    {
        return $this->isAdmin($user);
    }

    private function isAdmin(User $user): bool
    {
        return $user->isAdmin();
    }
}
