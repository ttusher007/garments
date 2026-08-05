<?php

namespace App\Providers;

use App\Models\Permission;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Livewire\Blaze\Blaze;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Blaze::optimize()->in(resource_path('views/components'));

        // Super-admin roles bypass every authorization check.
        Gate::before(function ($user) {
            return method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin() ? true : null;
        });

        // Expose each stored permission as a Gate ability whose name matches the route name.
        // Guarded so artisan/migrations don't fail before the table exists.
        if (Schema::hasTable('permissions')) {
            foreach (Permission::pluck('name') as $name) {
                Gate::define($name, fn ($user) => $user->hasPermissionTo($name));
            }
        }
    }
}
