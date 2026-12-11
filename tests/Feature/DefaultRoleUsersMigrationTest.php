<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DefaultRoleUsersMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_fresh_install_has_no_default_accounts_and_allows_an_admin_to_be_provisioned(): void
    {
        $this->assertDatabaseEmpty('users');
        $password = Str::random(24);

        $this->artisan('inventory:admin', ['email' => 'new-admin@example.test'])
            ->expectsQuestion('Kata sandi admin baru (minimal 12 karakter)', $password)
            ->assertSuccessful();

        $this->post(route('login.submit'), ['identity' => 'admin', 'password' => $password])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_upgrade_disables_accounts_still_using_the_legacy_password_and_preserves_rotated_accounts(): void
    {
        $legacy = User::factory()->create(['username' => 'renamed-operator', 'roles' => ['admin'], 'password' => '123456']);
        $password = Str::random(24);
        $rotated = User::factory()->create(['username' => 'admin', 'roles' => ['admin'], 'password' => $password]);

        $migration = require database_path('migrations/2026_12_11_202435_quarantine_legacy_default_inventory_accounts.php');
        $migration->up();
        $migration->up();

        $legacy->refresh();
        $this->assertFalse($legacy->active);
        $this->assertFalse(Hash::check('123456', $legacy->password));
        $this->assertNull($legacy->remember_token);
        $this->assertSame(['admin'], $legacy->roles);

        $this->actingAs($legacy)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post(route('login.submit'), ['identity' => $rotated->username, 'password' => $password])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($rotated);
    }

    public function test_admin_role_has_full_access_to_all_permissions_and_system_pages(): void
    {
        $admin = User::factory()->create(['roles' => ['admin']]);
        $this->assertSame(['admin'], $admin->roles);

        foreach (['master', 'operate', 'draft', 'approve', 'analyze', 'audit', 'configure', 'export'] as $permission) {
            $this->assertTrue($admin->can($permission), "Admin must have [{$permission}] permission.");
        }

        $this->actingAs($admin);

        foreach ([
            route('dashboard'),
            route('master.index'),
            route('master.form', 'medicines'),
            route('users'),
            route('inventory.index'),
            route('inventory.form'),
            route('batches'),
            route('opname.index'),
            route('opname.form'),
            route('purchase.index'),
            route('purchase.form'),
            route('analysis.index', 'min-max'),
            route('analysis.index', 'fsn'),
            route('analysis.index', 'rekomendasi'),
            route('analysis.sensitivity'),
            route('alerts'),
            route('settings'),
            route('audit'),
            route('reports'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->post(route('analysis.calculate'))->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('reports.export', ['type' => 'stock']))->assertOk()->assertDownload();
    }
}
