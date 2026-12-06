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

/**
 * Service provider utama aplikasi untuk mendaftarkan Gate otorisasi berbasis peran,
 * View Composer ringkasan peringatan pada lonceng topbar, dan template paginasi bawaan.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Inisialisasi seluruh hak akses (Gate), composer lonceng notifikasi, dan paginasi.
     *
     * Catatan hak akses:
     * - Peran `admin` memiliki akses penuh ke seluruh fitur sistem.
     * - Peran `clerk` (Petugas) dan `pharmacist` (Apoteker) dibatasi sesuai matriks izin di bawah.
     */
    public function boot(): void
    {
        foreach ([
            'master' => ['admin'],
            'operate' => ['admin', 'clerk'],
            'draft' => ['admin', 'clerk', 'pharmacist'],
            'approve' => ['admin', 'pharmacist'],
            'analyze' => ['admin', 'clerk', 'pharmacist'],
            'audit' => ['admin', 'pharmacist'],
            'configure' => ['admin', 'pharmacist'],
            'export' => ['admin', 'clerk', 'pharmacist'],
        ] as $permission => $roles) {
            Gate::define(
                $permission,
                fn (User $user): bool => $user->active && (
                    in_array('admin', $user->roles ?? [], true)
                    || (bool) array_intersect($user->roles ?? [], $roles)
                ),
            );
        }

        // Menyediakan jumlah ringkasan peringatan (Stok perlu tindakan, Stok berlebih, Akan kedaluwarsa) ke komponen layout utama.
        View::composer('components.layout', function (BladeView $view): void {
            $run = app(InventoryAnalysis::class)->latest();
            $overstock = $run
                ? $run->results()->where('stock_status', 'overstock')->whereHas('medicine', fn ($q) => $q->where('active', true))->count()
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
