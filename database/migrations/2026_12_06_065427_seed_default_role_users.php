<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Migrasi data akun login bawaan untuk semua peran (`admin`, `petugas`/`clerk`, `apoteker`/`pharmacist`, dan `simulasi`)
 * dengan kata sandi standar `123456` agar siap pakai langsung setelah `php artisan migrate`.
 */
return new class extends Migration
{
    /**
     * Menambahkan atau memperbarui akun default semua peran secara idempoten (aman untuk MySQL maupun SQLite).
     */
    public function up(): void
    {
        $now = now();
        $password = Hash::make('123456');

        $accounts = [
            [
                'name' => 'Admin',
                'username' => 'admin',
                'email' => 'admin@apotek.local',
                'roles' => ['admin'],
            ],
            [
                'name' => 'Petugas',
                'username' => 'petugas',
                'email' => 'petugas@apotek.local',
                'roles' => ['clerk'],
            ],
            [
                'name' => 'Apoteker',
                'username' => 'apoteker',
                'email' => 'apoteker@apotek.local',
                'roles' => ['pharmacist'],
            ],
            [
                'name' => 'Operator Simulasi',
                'username' => 'simulasi',
                'email' => 'simulasi@example.test',
                'roles' => ['admin', 'clerk', 'pharmacist'],
            ],
        ];

        foreach ($accounts as $account) {
            $existing = DB::table('users')
                ->where('username', $account['username'])
                ->orWhere('email', $account['email'])
                ->first();

            $payload = [
                'name' => $account['name'],
                'username' => $account['username'],
                'email' => $account['email'],
                'password' => $password,
                'roles' => json_encode($account['roles'], JSON_THROW_ON_ERROR),
                'active' => true,
                'updated_at' => $now,
            ];

            if ($existing !== null) {
                DB::table('users')->where('id', $existing->id)->update($payload);
            } else {
                DB::table('users')->insert($payload + [
                    'email_verified_at' => $now,
                    'created_at' => $now,
                ]);
            }
        }
    }

    /**
     * Menghapus akun default bawaan saat migrasi di-rollback.
     */
    public function down(): void
    {
        DB::table('users')
            ->whereIn('username', ['admin', 'petugas', 'apoteker', 'simulasi'])
            ->delete();
    }
};
