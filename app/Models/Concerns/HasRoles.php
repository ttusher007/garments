<?php

namespace App\Models\Concerns;

use App\Models\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Role/permission helpers for the User model: users have roles, roles have permissions,
 * and a route's name is the permission key. A role flagged is_super bypasses every check.
 */
trait HasRoles
{
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    public function assignRole(string|Role $role): void
    {
        $role = $role instanceof Role ? $role : Role::where('name', $role)->firstOrFail();
        $this->roles()->syncWithoutDetaching($role);
    }

    public function syncRoles(array $roleIds): void
    {
        $this->roles()->sync($roleIds);
    }

    public function hasRole(string|array $roles): bool
    {
        $this->loadMissing('roles');
        $names = $this->roles->pluck('name');

        foreach ((array) $roles as $role) {
            if ($names->contains($role)) {
                return true;
            }
        }

        return false;
    }

    public function isSuperAdmin(): bool
    {
        $this->loadMissing('roles');

        return $this->roles->contains('is_super', true);
    }

    public function hasPermissionTo(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $this->loadMissing('roles.permissions');

        return $this->roles->some(
            fn (Role $role) => $role->permissions->contains('name', $permission)
        );
    }
}
