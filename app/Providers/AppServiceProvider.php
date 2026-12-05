<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach ([
            'master' => ['admin'],
            'operate' => ['clerk'],
            'draft' => ['clerk', 'pharmacist'],
            'approve' => ['pharmacist'],
            'analyze' => ['clerk', 'pharmacist'],
            'audit' => ['admin', 'pharmacist'],
            'configure' => ['admin', 'pharmacist'],
            'export' => ['clerk', 'admin', 'pharmacist'],
        ] as $permission => $roles) {
            Gate::define($permission, fn (User $user): bool => $user->active && (bool) array_intersect($user->roles ?? [], $roles));
        }

        Paginator::defaultView('components.pagination');
        Paginator::defaultSimpleView('components.pagination');
    }
}
