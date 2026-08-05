<?php

namespace App\Livewire\Concerns;

trait AuthorizesAccess
{
    /**
     * Guard a full-page component. Because Livewire validates the component snapshot,
     * a user who cannot pass this in mount() can never obtain a valid component to call
     * its actions — so authorizing here also protects every subsequent Livewire request.
     * Super admins pass via the Gate::before bypass.
     */
    protected function authorizePage(string $permission): void
    {
        // Checked against the role/permission relationship directly (not the Gate) so it does
        // not depend on gates having been registered at boot time. Super admins pass via
        // hasPermissionTo(). This is the authoritative per-component guard.
        abort_unless(auth()->check() && auth()->user()->hasPermissionTo($permission), 403);
    }

    /** Restrict destructive or override actions to the Super Admin role only. */
    protected function authorizeSuperAdmin(): void
    {
        abort_unless(auth()->check() && auth()->user()->isSuperAdmin(), 403);
    }
}
