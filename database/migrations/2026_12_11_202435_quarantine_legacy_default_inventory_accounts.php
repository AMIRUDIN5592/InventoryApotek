<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('users')->select('id', 'password')->chunkById(100, function ($accounts): void {
            foreach ($accounts as $account) {
                // Recognize the retired shared password in salted hashes without logging it.
                if (! password_verify('123456', $account->password)) {
                    continue;
                }

                DB::table('users')->where('id', $account->id)->where('password', $account->password)->update([
                    'active' => false,
                    'password' => Hash::make(Str::random(64)),
                    'remember_token' => null,
                    'updated_at' => now(),
                ]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Rolling back must never restore an exposed credential.
    }
};
