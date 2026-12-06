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
}
