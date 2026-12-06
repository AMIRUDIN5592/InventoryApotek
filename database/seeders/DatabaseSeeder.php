<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder utama aplikasi: memanggil `DemoInventorySeeder` ketika mode simulasi lokal aktif (`INVENTORY_SIMULATION=true`).
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Menjalankan proses seeding database sesuai konfigurasi lingkungan.
     */
    public function run(): void
    {
        if (config('inventory.simulation')) {
            $this->call(DemoInventorySeeder::class);
        }
    }
}
