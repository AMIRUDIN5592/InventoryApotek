<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migrasi utama skema database persediaan apotek (master data, batch, ledger mutasi,
 * stock opname, purchase order, parameter versi, snapshot analisis Min-Max/FSN, peringatan dini, dan log audit).
 */
return new class extends Migration
{
    /**
     * Membuat seluruh tabel persediaan, menambah kolom peran pada `users`, dan mengisi parameter baseline PRD v1.0.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique();
            $table->json('roles')->nullable();
            $table->boolean('active')->default(true);
        });
        foreach (['categories', 'units', 'suppliers'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name', 120);
                $table->boolean('active')->default(true);
                if ($name === 'suppliers') {
                    $table->string('contact', 180)->nullable();
                }
                $table->timestamps();
            });
        }
        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 140)->index();
            $table->string('strength', 60)->nullable();
            $table->string('form', 60);
            $table->foreignId('category_id')->constrained();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('supplier_id')->nullable()->constrained();
            $table->boolean('active')->default(true)->index();
            $table->date('coverage_from')->nullable();
            $table->text('coverage_source')->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamps();
        });
        Schema::create('medicine_units', function (Blueprint $table) {
            $table->foreignId('medicine_id')->constrained();
            $table->foreignId('unit_id')->constrained();
            $table->unsignedInteger('factor');
            $table->primary(['medicine_id', 'unit_id']);
        });
        Schema::create('medicine_supplier', function (Blueprint $table) {
            $table->foreignId('medicine_id')->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->primary(['medicine_id', 'supplier_id']);
        });
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained();
            $table->string('number', 80);
            $table->date('expires_on');
            $table->dateTime('received_at');
            $table->unsignedInteger('balance')->default(0);
            $table->string('status', 24)->default('eligible');
            $table->timestamps();
            $table->unique(['medicine_id', 'number']);
            $table->index(['medicine_id', 'status', 'expires_on', 'received_at']);
        });
        Schema::create('batch_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('status', 24);
            $table->dateTime('effective_at', 6);
            $table->string('reason', 500);
            $table->index(['batch_id', 'effective_at']);
        });
        Schema::create('parameters', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('period')->default(90);
            $table->decimal('fast_threshold', 5, 2)->default(50);
            $table->unsignedSmallInteger('minimum_available')->default(30);
            $table->decimal('manual_lead', 7, 3)->nullable();
            $table->decimal('review_days', 7, 3)->nullable();
            $table->unsignedSmallInteger('dte_critical')->default(30);
            $table->unsignedSmallInteger('dte_high')->default(60);
            $table->unsignedSmallInteger('dte_early')->default(90);
            $table->foreignId('user_id')->nullable()->constrained();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('effective_at')->nullable();
            $table->string('reason', 500);
            $table->timestamps();
        });
        Schema::create('analysis_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parameter_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->date('start_on');
            $table->date('end_on');
            $table->string('status', 24)->default('running');
            $table->dateTime('completed_at')->nullable();
            $table->string('reason', 500);
            $table->timestamps();
            $table->index(['status', 'id']);
        });
        Schema::create('analysis_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analysis_run_id')->constrained();
            $table->foreignId('medicine_id')->constrained();
            $table->unsignedBigInteger('revision');
            $table->string('stock_status', 24)->index();
            $table->string('fsn', 24)->index();
            $table->unsignedInteger('available')->nullable();
            $table->unsignedBigInteger('outstanding');
            $table->unsignedBigInteger('position')->nullable();
            $table->unsignedBigInteger('recommended')->nullable();
            $table->unsignedTinyInteger('priority');
            $table->json('metrics');
            $table->json('days');
            $table->unique(['analysis_run_id', 'medicine_id']);
        });
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 50)->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->string('status', 24)->default('draft')->index();
            $table->date('eta')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->text('reason');
            $table->timestamps();
        });
        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained();
            $table->foreignId('medicine_id')->constrained();
            $table->foreignId('analysis_result_id')->nullable()->constrained();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('received')->default(0);
            $table->dateTime('first_received_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->unique(['purchase_order_id', 'medicine_id']);
        });
        Schema::create('movements', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->string('type', 24);
            $table->string('status', 24)->default('draft');
            $table->string('reference', 100);
            $table->string('receipt_key', 150)->nullable()->unique();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('posted_by')->nullable()->constrained('users');
            $table->foreignId('supplier_id')->nullable()->constrained();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('movements');
            $table->dateTime('occurred_at', 6)->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('draft')->nullable();
            $table->timestamps();
            $table->index(['status', 'occurred_at']);
        });
        Schema::create('movement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('movement_id')->constrained();
            $table->foreignId('medicine_id')->constrained();
            $table->foreignId('batch_id')->constrained();
            $table->foreignId('purchase_line_id')->nullable()->constrained();
            $table->integer('delta');
            $table->unsignedInteger('balance_before');
            $table->unsignedInteger('balance_after');
            $table->foreignId('unit_id')->constrained();
            $table->unsignedInteger('factor');
            $table->index(['medicine_id', 'movement_id']);
        });
        Schema::create('opnames', function (Blueprint $table) {
            $table->id();
            $table->string('number', 50)->unique();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->foreignId('movement_id')->nullable()->constrained();
            $table->string('status', 24)->default('pending');
            $table->dateTime('cutoff', 6);
            $table->string('reason', 500);
            $table->string('decision', 500)->nullable();
            $table->timestamps();
        });
        Schema::create('opname_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opname_id')->constrained();
            $table->foreignId('batch_id')->constrained();
            $table->unsignedInteger('system_balance');
            $table->unsignedInteger('physical_balance');
            $table->unsignedBigInteger('last_line_id');
            $table->unique(['opname_id', 'batch_id']);
        });
        Schema::create('history_gaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained();
            $table->date('day');
            $table->string('reason', 500);
            $table->unique(['medicine_id', 'day']);
        });
        Schema::create('recommendation_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('analysis_result_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('action', 24);
            $table->string('reason', 500);
            $table->timestamps();
        });
        Schema::create('inventory_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('condition_key', 100)->unique();
            $table->foreignId('medicine_id')->constrained();
            $table->foreignId('batch_id')->nullable()->constrained();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users');
            $table->string('kind', 24);
            $table->string('severity', 24);
            $table->string('message', 255);
            $table->dateTime('acknowledged_at')->nullable();
            $table->dateTime('resolved_at')->nullable()->index();
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('action', 80);
            $table->string('subject', 150);
            $table->json('changes')->nullable();
            $table->dateTime('created_at')->index();
        });

        DB::table('parameters')->insert([
            'reason' => 'Baseline PRD v1.0', 'effective_at' => now(),
            'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Menghapus seluruh tabel persediaan dan mengembalikan perubahan kolom pada tabel `users`.
     */
    public function down(): void
    {
        foreach (['audit_logs', 'inventory_alerts', 'recommendation_actions', 'history_gaps', 'opname_lines',
            'opnames', 'movement_lines', 'movements', 'purchase_lines', 'purchase_orders',
            'analysis_results', 'analysis_runs', 'parameters', 'batch_events', 'batches',
            'medicine_supplier', 'medicine_units', 'medicines', 'suppliers', 'categories', 'units'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'roles', 'active']);
        });
    }
};
