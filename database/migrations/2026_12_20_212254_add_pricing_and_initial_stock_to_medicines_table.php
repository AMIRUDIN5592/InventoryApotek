<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan kolom harga beli, harga jual, dan stok awal pada tabel master obat (`medicines`).
 */
return new class extends Migration
{
    /**
     * Menambahkan kolom `purchase_price`, `selling_price`, dan `initial_stock`.
     */
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table): void {
            $table->decimal('purchase_price', 15, 2)->default(0)->after('supplier_id');
            $table->decimal('selling_price', 15, 2)->default(0)->after('purchase_price');
            $table->unsignedInteger('initial_stock')->default(0)->after('selling_price');
        });
    }

    /**
     * Menghapus kolom harga beli, harga jual, dan stok awal saat rollback.
     */
    public function down(): void
    {
        Schema::table('medicines', function (Blueprint $table): void {
            $table->dropColumn(['purchase_price', 'selling_price', 'initial_stock']);
        });
    }
};
