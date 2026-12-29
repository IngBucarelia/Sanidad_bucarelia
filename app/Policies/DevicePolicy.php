<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;

class DevicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['devices.view', 'devices.manage']);
    }

    public function view(User $user, Device $device): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Device $device): bool
    {
        return $user->hasPermission('devices.manage');
    }
}
