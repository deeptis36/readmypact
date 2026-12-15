<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        foreach (['access-admin', 'manage-roles'] as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->role !== null && ! $user->role->isMember()
                && DB::table('role_permissions')
                    ->where('role', $user->role?->value)->where('permission', $permission)->exists());
        }
    }
}
