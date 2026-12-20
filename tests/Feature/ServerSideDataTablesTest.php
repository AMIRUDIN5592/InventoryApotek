<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\InventoryAlert;
use App\Models\Medicine;
use App\Models\Movement;
use App\Models\Opname;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\InventoryAnalysis;
use App\Services\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServerSideDataTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_server_side_datatable_endpoints_return_valid_json_with_search_sorting_and_pagination(): void
    {
        $actor = User::factory()->create(['roles' => ['admin', 'clerk', 'pharmacist']]);
        User::factory()->create(['username' => 'apoteker', 'roles' => ['pharmacist']]);

        $cat = Category::create(['code' => 'DT-CAT', 'name' => 'Analgesik']);
        $unit = Unit::create(['code' => 'DT-TAB', 'name' => 'Tablet']);
        $sup = Supplier::create(['code' => 'DT-SUP', 'name' => 'PBF Cepat']);

        $medA = Medicine::create([
            'code' => 'DT-001', 'name' => 'Amoxicillin', 'form' => 'Tablet',
            'category_id' => $cat->id, 'unit_id' => $unit->id, 'supplier_id' => $sup->id,
            'coverage_from' => today()->subDays(40),
        ]);
        $medB = Medicine::create([
            'code' => 'DT-002', 'name' => 'Zinc Forte', 'form' => 'Tablet',
            'category_id' => $cat->id, 'unit_id' => $unit->id, 'supplier_id' => $sup->id,
            'coverage_from' => today()->subDays(40),
        ]);

        $batch = $medA->batches()->create([
            'number' => 'DT-B01', 'expires_on' => today()->addDays(20), 'received_at' => now(),
        ]);
        $ledger = app(StockLedger::class);
        $ledger->apply($ledger->direct('opening', $actor->id, 'DT-REF-1', 'Saldo awal'), $batch, 25, $unit->id, 1);

        $opname = Opname::create([
            'number' => 'OPN-DT-1', 'user_id' => $actor->id, 'cutoff' => now(),
            'reason' => 'Cek stok rak', 'status' => 'pending',
        ]);
        $opname->lines()->create([
            'batch_id' => $batch->id, 'system_balance' => 25, 'physical_balance' => 24, 'last_line_id' => 1,
        ]);

        $po = PurchaseOrder::create([
            'number' => 'PO-DT-1', 'supplier_id' => $sup->id, 'user_id' => $actor->id,
            'status' => 'sent', 'eta' => today()->addDays(3), 'sent_at' => now(), 'reason' => 'Restok uji',
        ]);
        $po->lines()->create(['medicine_id' => $medA->id, 'quantity' => 50]);

        app(InventoryAnalysis::class)->run($actor->id, 'Snapshot DT');

        AuditLog::create(['user_id' => $actor->id, 'action' => 'dt.probe', 'subject' => 'test:dt', 'created_at' => now()]);

        $this->actingAs($actor);

        // 1. Master data (medicines, categories, units, suppliers) + search & order
        $this->getJson(route('master.index', [
            'dt' => 1, 'draw' => 2, 'section' => 'medicines', 'start' => 0, 'length' => 1,
            'order' => [['column' => 1, 'dir' => 'desc']],
        ]))->assertOk()
            ->assertJsonPath('draw', 2)
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 2)
            ->assertJsonCount(1, 'data')
            ->assertJsonCount(11, 'data.0');

        $this->getJson(route('master.index', [
            'dt' => 1, 'draw' => 3, 'section' => 'medicines', 'search' => ['value' => 'Amoxicillin'],
        ]))->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(1, 'data');

        $this->getJson(route('master.index', ['dt' => 1, 'section' => 'suppliers']))
            ->assertOk()->assertJsonCount(5, 'data.0');
        $this->getJson(route('master.index', ['dt' => 1, 'section' => 'categories']))
            ->assertOk()->assertJsonCount(4, 'data.0');

        // 2. Users
        $this->getJson(route('users', ['dt' => 1, 'draw' => 4, 'search' => ['value' => 'apoteker']]))
            ->assertOk()
            ->assertJsonPath('draw', 4)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(4, 'data.0');

        // 3. Movements
        $this->getJson(route('inventory.index', ['dt' => 1, 'search' => ['value' => 'DT-REF-1']]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(7, 'data.0');

        // 4. Batches + 5. Batch detail lines
        $this->getJson(route('batches', ['dt' => 1, 'search' => ['value' => 'DT-B01']]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(7, 'data.0');

        $this->getJson(route('batch.show', ['batch' => $batch->id, 'dt' => 1]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonCount(5, 'data.0');

        // 6. Opnames
        $this->getJson(route('opname.index', ['dt' => 1, 'search' => ['value' => 'OPN-DT-1']]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(6, 'data.0');

        // 7. Purchase orders
        $this->getJson(route('purchase.index', ['dt' => 1, 'search' => ['value' => 'PO-DT-1']]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(5, 'data.0');

        // 8. Analysis (min-max, fsn, rekomendasi)
        $this->getJson(route('analysis.index', ['mode' => 'min-max', 'dt' => 1]))
            ->assertOk()->assertJsonCount(10, 'data.0');
        $this->getJson(route('analysis.index', ['mode' => 'fsn', 'dt' => 1]))
            ->assertOk()->assertJsonCount(8, 'data.0');
        $this->getJson(route('analysis.index', ['mode' => 'rekomendasi', 'dt' => 1]))
            ->assertOk()->assertJsonCount(12, 'data.0');

        // 9. Alerts
        $this->assertTrue(InventoryAlert::query()->exists());
        $this->getJson(route('alerts', ['dt' => 1]))
            ->assertOk()->assertJsonCount(5, 'data.0');

        // 10. Settings / Parameters
        $this->getJson(route('settings', ['dt' => 1]))
            ->assertOk()->assertJsonCount(4, 'data.0');

        // 11. Audit
        $this->getJson(route('audit', ['dt' => 1, 'search' => ['value' => 'dt.probe']]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(5, 'data.0');

        // 12. Reports (stock, movement, expiry, minmax)
        $this->getJson(route('reports', ['dt' => 1, 'type' => 'stock', 'search' => ['value' => 'Amoxicillin']]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonCount(6, 'data.0');

        $this->getJson(route('reports', ['dt' => 1, 'type' => 'expiry']))
            ->assertOk()->assertJsonCount(8, 'data.0');
    }

    public function test_master_medicine_saves_and_displays_prices_initial_stock_and_computed_minmax(): void
    {
        $admin = User::factory()->create(['roles' => ['admin'], 'active' => true]);
        $cat = Category::create(['code' => 'M-CAT', 'name' => 'Analgesik']);
        $unit = Unit::create(['code' => 'M-TAB', 'name' => 'Tablet']);
        $sup = Supplier::create(['code' => 'M-SUP', 'name' => 'PBF Utama']);

        $this->actingAs($admin);

        $this->post(route('master.store', ['medicines']), [
            'code' => 'OBT-PRICE',
            'name' => 'Bodrexin',
            'strength' => '80 mg',
            'form' => 'Tablet',
            'category_id' => $cat->id,
            'unit_id' => $unit->id,
            'supplier_id' => $sup->id,
            'purchase_price' => 1200,
            'selling_price' => 1800,
            'initial_stock' => 75,
            'active' => 1,
        ])->assertRedirect(route('master.index', ['section' => 'medicines']))
            ->assertSessionHasNoErrors();

        $medicine = Medicine::query()->where('code', 'OBT-PRICE')->firstOrFail();
        $this->assertSame('1200.00', (string) $medicine->purchase_price);
        $this->assertSame('1800.00', (string) $medicine->selling_price);
        $this->assertSame(75, $medicine->initial_stock);

        $this->get(route('master.index', ['section' => 'medicines']))
            ->assertOk()
            ->assertSee('Kode obat')
            ->assertSee('Nama obat')
            ->assertSee('Kategori obat')
            ->assertSee('Satuan obat')
            ->assertSee('Distributor/supplier utama')
            ->assertSee('Harga beli')
            ->assertSee('Harga jual')
            ->assertSee('Stok awal')
            ->assertSee('Stok min / maks')
            ->assertSee('Status obat')
            ->assertSee('Rp 1.200')
            ->assertSee('Rp 1.800');
    }
}
