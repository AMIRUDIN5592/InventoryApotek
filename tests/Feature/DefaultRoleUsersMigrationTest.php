<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DefaultRoleUsersMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_seeds_all_default_role_users_with_shared_password(): void
    {
        $expected = [
            'admin' => ['email' => 'admin@apotek.local', 'roles' => ['admin']],
            'petugas' => ['email' => 'petugas@apotek.local', 'roles' => ['clerk']],
            'apoteker' => ['email' => 'apoteker@apotek.local', 'roles' => ['pharmacist']],
            'simulasi' => ['email' => 'simulasi@example.test', 'roles' => ['admin', 'clerk', 'pharmacist']],
        ];

        foreach ($expected as $username => $details) {
            $user = User::query()->where('username', $username)->first();

            $this->assertNotNull($user, "Default user [{$username}] was not created by migration.");
            $this->assertSame($details['email'], $user->email);
            $this->assertSame($details['roles'], $user->roles);
            $this->assertTrue($user->active);
            $this->assertTrue(Hash::check('123456', $user->password));
        }
    }

    public function test_each_default_role_user_can_log_in_with_default_password(): void
    {
        foreach (['admin', 'petugas', 'apoteker', 'simulasi'] as $username) {
            $this->post(route('login.submit'), [
                'identity' => $username,
                'password' => '123456',
            ])->assertRedirect(route('dashboard'));

            $this->assertAuthenticated();
            $this->post(route('logout'))->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_admin_role_has_full_access_to_all_permissions_and_system_pages(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();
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
