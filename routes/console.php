<?php

use App\Models\User;
use App\Services\InventoryAnalysis;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/*
|--------------------------------------------------------------------------
| Perintah Artisan & Jadwal Otomatis Persediaan
|--------------------------------------------------------------------------
*/

Artisan::command('inventory:setup', function (): int {
    $database = database_path('database.sqlite');
    $configured = config('database.connections.sqlite.database');
    if (! app()->isLocal() || config('database.default') !== 'sqlite' || filled(config('database.connections.sqlite.url')) || ! is_string($configured)
        || ($configured !== $database && (! is_file($database) || realpath($configured) !== realpath($database)))) {
        $this->error('Setup otomatis hanya tersedia untuk SQLite lokal proyek. Gunakan langkah konfigurasi database pada README untuk koneksi lain.');

        return 1;
    }

    if (! extension_loaded('pdo_sqlite')) {
        $this->error('Aktifkan ekstensi pdo_sqlite pada PHP CLI, lalu jalankan composer setup kembali.');

        return 1;
    }

    if (blank(config('app.key'))) {
        if (! is_file(app()->environmentFilePath())) {
            $this->error('File .env belum tersedia. Jalankan composer setup.');

            return 1;
        }
        $this->call('key:generate', ['--no-interaction' => true]);
        if (blank(config('app.key'))) {
            return 1;
        }
    }

    if (! is_file($database) && ! touch($database)) {
        $this->error('File SQLite lokal tidak dapat dibuat.');

        return 1;
    }

    if (Schema::getTables() === [] && $this->call('migrate', ['--no-interaction' => true]) !== 0) {
        return 1;
    }

    $migrator = app('migrator');
    if (! $migrator->repositoryExists()
        || array_diff(array_keys($migrator->getMigrationFiles(database_path('migrations'))), $migrator->getRepository()->getRan())) {
        $this->error('Database lokal sudah berisi data dengan migrasi tertunda. Tinjau upgrade pada README sebelum menjalankan php artisan migrate.');

        return 1;
    }

    if (User::query()->doesntExist()) {
        DB::transaction(function (): void {
            $password = Str::random(32);
            User::create([
                'name' => 'Administrator Lokal',
                'username' => 'admin-lokal',
                'email' => 'admin-lokal@example.test',
                'password' => $password,
                'roles' => ['admin'],
                'active' => true,
            ]);
            $credentials = 'URL '.config('app.url')."\nUsername admin-lokal\nKata sandi ".$password."\n";
            if (! Storage::disk('local')->put('development-admin.txt', $credentials, 'private')) {
                throw new RuntimeException('Kredensial administrator lokal tidak dapat disimpan.');
            }
        });
        $this->info('Kredensial administrator tersimpan di storage/app/private/development-admin.txt.');
    } elseif (User::query()->where('active', true)->whereJsonContains('roles', 'admin')->doesntExist()) {
        $this->warn('Database ini belum memiliki admin aktif. Gunakan php artisan inventory:admin dengan email dan username yang unik.');
    }

    $this->info('Setup selesai. Jalankan composer dev.');

    return 0;
})->purpose('Siapkan database SQLite dan administrator pengembangan');

Artisan::command('inventory:dev {--port=8785 : Port web server} {--no-scheduler : Gunakan scheduler yang sudah berjalan}', function (): int {
    if (! app()->isLocal() || blank(config('app.key'))) {
        $this->error('Perintah ini memerlukan APP_ENV=local dan APP_KEY. Untuk instalasi baru, jalankan composer setup.');

        return 1;
    }

    $port = filter_var($this->option('port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($port === false) {
        $this->error('Pilih port antara 1 dan 65535.');

        return 1;
    }

    $server = new Process([PHP_BINARY, 'artisan', 'serve', '--host=127.0.0.1', '--port='.$port, '--no-interaction'], base_path(), timeout: null);
    $scheduler = $this->option('no-scheduler')
        ? null
        : new Process([PHP_BINARY, 'artisan', 'schedule:work', '--whisper', '--no-interaction'], base_path(), timeout: null);
    $writeOutput = fn (string $type, string $buffer) => $this->output->write($buffer, false, OutputInterface::OUTPUT_RAW);
    $stopping = false;
    $stop = function (int $signal) use (&$stopping): void {
        $stopping = true;
    };
    $windows = function_exists('sapi_windows_set_ctrl_handler');
    if ($windows) {
        sapi_windows_set_ctrl_handler($stop);
    } else {
        $this->trap(fn () => [SIGINT, SIGTERM], $stop);
    }

    try {
        $server->start($writeOutput);
        $scheduler?->start($writeOutput);

        while (! $stopping && $server->isRunning() && ($scheduler === null || $scheduler->isRunning())) {
            usleep(100_000);
        }

        if ($stopping) {
            return 0;
        }

        $this->error($server->isRunning() ? 'Scheduler berhenti.' : 'Web server berhenti.');

        return $server->getExitCode() ?: ($scheduler?->getExitCode() ?: 1);
    } finally {
        $scheduler?->stop(2);
        $server->stop(2);
        if ($windows) {
            sapi_windows_set_ctrl_handler($stop, false);
        }
    }
})->purpose('Jalankan web server dan scheduler pengembangan');

// Menjalankan snapshot perhitungan Min-Max, FSN, dan pembaruan peringatan secara manual/CLI.
Artisan::command('inventory:analyze {--if-due : Perbarui hanya jika snapshot belum mutakhir}', function (InventoryAnalysis $analysis): void {
    $ifDue = (bool) $this->option('if-due');
    $run = $analysis->run(null, $ifDue ? 'Analisis terjadwal' : 'Analisis manual via CLI', $ifDue);
    $this->info('Snapshot analisis #'.$run->id.' tersedia.');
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

// Periksa ulang setiap sepuluh menit agar jadwal yang terlewat dapat menyusul pada hari yang sama.
Schedule::command('inventory:analyze --if-due')
    ->everyTenMinutes()
    ->timezone('Asia/Jakarta')
    ->between('00:10', '23:59')
    ->withoutOverlapping(30);
