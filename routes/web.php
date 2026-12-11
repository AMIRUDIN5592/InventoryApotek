<?php

use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\ReportController;
use App\Http\Middleware\ActiveAccount;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rute Web Aplikasi Persediaan Apotek Tobat Farma Dua
|--------------------------------------------------------------------------
| Seluruh rute operasional berada di bawah middleware `auth` dan `ActiveAccount`.
| Pembatasan hak akses spesifik menggunakan Gate (`can:...`) yang didefinisikan
| di AppServiceProvider (peran `admin` memiliki akses penuh ke seluruh rute).
*/

// Rute autentikasi untuk tamu (belum login)
Route::middleware('guest')->group(function (): void {
    Route::get('/masuk', [AuthController::class, 'show'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->middleware('throttle:30,1')->name('login.submit');
});

// Rute ruang kerja terautentikasi
Route::middleware(['auth', ActiveAccount::class])->group(function (): void {
    // Keluar sesi & dashboard ringkasan utama
    Route::post('/keluar', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', [AnalysisController::class, 'dashboard'])->name('dashboard');

    // Modul Master Data (Obat, Kategori, Satuan, Distributor) & Manajemen Pengguna
    Route::get('/master', [MasterController::class, 'index'])->name('master.index');
    Route::get('/master/{section}/form/{id?}', [MasterController::class, 'form'])->whereNumber('id')->name('master.form')->middleware('can:master');
    Route::post('/master/{section}/{id?}', [MasterController::class, 'store'])->whereNumber('id')->name('master.store')->middleware('can:master');
    Route::post('/obat/{medicine}/cakupan', [MasterController::class, 'coverage'])->name('medicine.coverage')->middleware('can:approve');
    Route::get('/pengguna', [MasterController::class, 'users'])->name('users')->middleware('can:master');
    Route::post('/pengguna', [MasterController::class, 'saveUser'])->name('users.store')->middleware('can:master');

    // Modul Mutasi Stok (Penerimaan, Pengeluaran FEFO, Retur, Saldo Awal, Koreksi) & Batch
    Route::get('/mutasi', [InventoryController::class, 'index'])->name('inventory.index');
    Route::get('/mutasi/baru', [InventoryController::class, 'form'])->name('inventory.form')->middleware('can:draft');
    Route::post('/mutasi', [InventoryController::class, 'draft'])->name('inventory.draft')->middleware('can:draft');
    Route::patch('/mutasi/{movement}/draft', [InventoryController::class, 'updateDraft'])->name('inventory.update-draft')->middleware('can:draft');
    Route::get('/mutasi/{movement}', [InventoryController::class, 'show'])->name('inventory.show');
    Route::post('/mutasi/{movement}', [InventoryController::class, 'transition'])->name('inventory.transition');
    Route::get('/batch', [InventoryController::class, 'batches'])->name('batches');
    Route::get('/batch/{batch}', [InventoryController::class, 'batch'])->name('batch.show');
    Route::post('/batch/{batch}/status', [InventoryController::class, 'batchStatus'])->name('batch.status')->middleware('can:approve');

    // Modul Stock Opname (Hitung fisik & persetujuan penyesuaian saldo)
    Route::get('/opname', [InventoryController::class, 'opnames'])->name('opname.index');
    Route::get('/opname/baru', [InventoryController::class, 'opnameForm'])->name('opname.form')->middleware('can:operate');
    Route::post('/opname', [InventoryController::class, 'createOpname'])->name('opname.store')->middleware('can:operate');
    Route::get('/opname/{opname}', [InventoryController::class, 'showOpname'])->name('opname.show');
    Route::post('/opname/{opname}', [InventoryController::class, 'decideOpname'])->name('opname.decide')->middleware('can:approve');

    // Modul Purchase Order (Draft, persetujuan, pengiriman ke distributor, dan pembatalan)
    Route::get('/pesanan', [PurchaseController::class, 'index'])->name('purchase.index');
    Route::get('/pesanan/baru', [PurchaseController::class, 'form'])->name('purchase.form')->middleware('can:draft');
    Route::post('/pesanan', [PurchaseController::class, 'store'])->name('purchase.store')->middleware('can:draft');
    Route::get('/pesanan/{order}', [PurchaseController::class, 'show'])->name('purchase.show');
    Route::post('/pesanan/{order}', [PurchaseController::class, 'transition'])->name('purchase.transition');

    // Modul Analisis Persediaan (Min-Max Stock, FSN Analysis, Rekomendasi, & Uji Sensitivitas)
    Route::get('/analisis/sensitivitas', [AnalysisController::class, 'sensitivity'])->name('analysis.sensitivity');
    Route::get('/analisis/hasil/{result}', [AnalysisController::class, 'show'])->name('analysis.show');
    Route::post('/analisis/hasil/{result}', [AnalysisController::class, 'recommendation'])->name('analysis.recommendation')->middleware('can:approve');
    Route::post('/analisis/hitung', [AnalysisController::class, 'calculate'])->name('analysis.calculate')->middleware('can:analyze');
    Route::get('/analisis/{mode}', [AnalysisController::class, 'index'])->name('analysis.index');

    // Modul Peringatan Dini, Parameter Metode, Audit Aktivitas, & Laporan/Ekspor CSV
    Route::get('/peringatan', [AnalysisController::class, 'alerts'])->name('alerts');
    Route::post('/peringatan/{alert}', [AnalysisController::class, 'acknowledge'])->name('alerts.ack')->middleware('can:draft');
    Route::get('/parameter', [AnalysisController::class, 'settings'])->name('settings');
    Route::post('/parameter', [AnalysisController::class, 'parameter'])->name('settings.store')->middleware('can:configure');
    Route::post('/parameter/{parameter}/setujui', [AnalysisController::class, 'approveParameter'])->name('settings.approve')->middleware('can:approve');
    Route::get('/audit', [AnalysisController::class, 'audit'])->name('audit')->middleware('can:audit');
    Route::get('/laporan', [ReportController::class, 'index'])->name('reports');
    Route::get('/laporan/unduh', [ReportController::class, 'export'])->name('reports.export')->middleware('can:export');
});
