<?php

namespace Tests\Feature;

use Tests\TestCase;

class DevelopmentCommandsTest extends TestCase
{
    public function test_setup_refuses_to_migrate_a_mysql_connection(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        config(['database.default' => 'mysql']);

        $this->artisan('inventory:setup')
            ->expectsOutputToContain('Setup otomatis hanya tersedia untuk SQLite lokal proyek.')
            ->assertFailed();
    }

    public function test_setup_refuses_a_sqlite_connection_outside_the_project_file(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

        $this->artisan('inventory:setup')
            ->expectsOutputToContain('Setup otomatis hanya tersedia untuk SQLite lokal proyek.')
            ->assertFailed();
    }

    public function test_dev_rejects_an_invalid_port_before_starting_children(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->artisan('inventory:dev', ['--port' => '65536'])
            ->expectsOutputToContain('Pilih port antara 1 dan 65535.')
            ->assertFailed();
    }
}
