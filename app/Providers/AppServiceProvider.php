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
            $counts = $run
                ? $run->results()->selectRaw('stock_status, count(*) as total')->groupBy('stock_status')->pluck('total', 'stock_status')
                : collect();

            $urgent = (int) ($counts->get('stockout', 0) + $counts->get('critical', 0) + $counts->get('low', 0));
            $overstock = (int) $counts->get('overstock', 0);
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
