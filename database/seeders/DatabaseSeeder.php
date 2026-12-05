<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (config('inventory.simulation')) {
            $this->call(DemoInventorySeeder::class);
        }
    }
}
