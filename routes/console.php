<?php

use App\Models\User;
use App\Services\InventoryAnalysis;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/*
|--------------------------------------------------------------------------
| Perintah Artisan & Jadwal Otomatis Persediaan
|--------------------------------------------------------------------------
*/

// Menjalankan snapshot perhitungan Min-Max, FSN, dan pembaruan peringatan secara manual/CLI.
Artisan::command('inventory:analyze', function (InventoryAnalysis $analysis): void {
    $run = $analysis->run(null, 'Analisis terjadwal atau CLI');
    $this->info('Analisis #'.$run->id.' selesai.');
})->purpose('Hitung Min-Max, FSN, dan peringatan persediaan');

// Membuat akun administrator baru melalui CLI dengan validasi kata sandi minimal 12 karakter.
Artisan::command('inventory:admin {email} {--name=Administrator} {--username=admin}', function (): int {
    $data = [
        'email' => strtolower($this->argument('email')), 'name' => $this->option('name'), 'username' => strtolower($this->option('username')),
        'password' => $this->secret('Kata sandi admin baru (minimal 12 karakter)'),
    ];
    $validator = Validator::make($data, [
        'email' => 'required|email|max:190|unique:users', 'username' => 'required|alpha_dash:ascii|max:60|unique:users',
        'name' => 'required|string|max:120', 'password' => ['required', 'max:200', Password::min(12)],
    ]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }
    User::create($data + ['roles' => ['admin'], 'active' => true]);
    $this->info('Admin dibuat.');

    return 0;
})->purpose('Buat akun administrator pertama');

// Menjadwalkan analisis persediaan harian otomatis setiap pukul 00:10 WIB tanpa tumpang tindih proses.
Schedule::command('inventory:analyze')->dailyAt('00:10')->timezone('Asia/Jakarta')->withoutOverlapping();
