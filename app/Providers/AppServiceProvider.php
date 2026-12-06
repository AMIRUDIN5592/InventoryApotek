<?php

namespace App\Providers;

use App\Models\InventoryAlert;
use App\Models\User;
use App\Services\InventoryAnalysis;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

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

        View::composer('components.layout', function (BladeView $view): void {
            $run = app(InventoryAnalysis::class)->latest();
            $overstock = $run
                ? $run->results()->where('stock_status', 'overstock')->count()
                : 0;

            $urgent = InventoryAlert::query()
                ->whereNull('resolved_at')
                ->where('kind', 'stock')
                ->whereIn('severity', ['stockout', 'critical', 'low'])
                ->count();

            $expiry = InventoryAlert::query()
                ->whereNull('resolved_at')
                ->where('kind', 'expiry')
                ->whereIn('severity', ['critical', 'high', 'early', 'expiry', 'expired'])
                ->count();

            $view->with('bellSummary', [
                'urgent' => $urgent,
                'overstock' => $overstock,
                'expiry' => $expiry,
                'total' => $urgent + $overstock + $expiry,
            ]);
        });

        Paginator::defaultView('components.pagination');
        Paginator::defaultSimpleView('components.pagination');
    }
}
