<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Medicine;
use App\Models\Movement;
use App\Models\Parameter;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\InventoryAnalysis;
use App\Services\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LiveStockAnalysisSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_posting_po_receipt_and_issue_syncs_rekomendasi_minmax_dashboard_and_reports_immediately(): void
    {
        $admin = User::factory()->create(['roles' => ['admin']]);

        $cat = Category::create(['code' => 'SYNC-C', 'name' => 'Flu']);
        $tab = Unit::create(['code' => 'SYNC-TAB', 'name' => 'Tablet']);
        $strip = Unit::create(['code' => 'SYNC-STR', 'name' => 'Strip']);
        $sup = Supplier::create(['code' => 'SYNC-SUP', 'name' => 'PBF Sinkron']);

        Parameter::current()->update(['manual_lead' => 5]);

        $cetirizine = Medicine::create([
            'code' => 'SYNC-003', 'name' => 'Cetirizine', 'form' => 'Tablet',
            'category_id' => $cat->id, 'unit_id' => $tab->id, 'supplier_id' => $sup->id,
            'coverage_from' => today()->subDays(90),
        ]);
        $cetirizine->suppliers()->attach($sup);
        $cetirizine->conversions()->attach($strip->id, ['factor' => 10]);

        // Historical usage leaving Cetirizine at 0 stock (stockout)
        $past = today()->subDays(91)->setTime(8, 0);
        $oldBatch = $cetirizine->batches()->create([
            'number' => 'OLD-01', 'expires_on' => today()->addDays(120), 'received_at' => $past,
        ]);
        $ledger = app(StockLedger::class);
        $ledger->apply(Movement::create(['type' => 'opening', 'token' => (string) Str::uuid(), 'status' => 'posted', 'reference' => 'SYNC-OPEN', 'user_id' => $admin->id, 'posted_by' => $admin->id, 'occurred_at' => $past]), $oldBatch, 50, $tab->id, 1);
        for ($d = 1; $d <= 10; $d++) {
            $ledger->apply(Movement::create(['type' => 'issue', 'token' => (string) Str::uuid(), 'status' => 'posted', 'reference' => 'SYNC-OUT-'.$d, 'user_id' => $admin->id, 'posted_by' => $admin->id, 'occurred_at' => $past->copy()->addDays($d * 5)]), $oldBatch, -5, $tab->id, 1);
        }

        // Initial snapshot: Cetirizine is stockout (AS = 0, Q > 0)
        $analysis = app(InventoryAnalysis::class);
        $run = $analysis->run($admin->id, 'Snapshot awal');
        $initial = $run->results()->where('medicine_id', $cetirizine->id)->firstOrFail();
        $this->assertSame('stockout', $initial->stock_status);
        $this->assertSame(0, $initial->available);
        $this->assertGreaterThan(0, $initial->recommended);

        $this->actingAs($admin);

        $payload = [
            'supplier_id' => $sup->id,
            'result_id' => $initial->id,
            'reason' => 'Restok Cetirizine dengan penyesuaian jumlah',
            'lines' => [['medicine_id' => $cetirizine->id, 'quantity' => 1500]],
        ];
        $this->post(route('purchase.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $order = PurchaseOrder::query()->latest('id')->firstOrFail();
        $line = $order->lines()->firstOrFail();
        $this->assertSame($initial->recommended, $line->recommended_at_draft);

        $this->post(route('purchase.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $secondOrder = PurchaseOrder::query()->latest('id')->firstOrFail();
        $this->post(route('purchase.transition', $secondOrder), ['action' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();

        $this->post(route('purchase.transition', $order), ['action' => 'approve_and_send'])->assertRedirect()->assertSessionHasNoErrors();

        $afterSend = $analysis->latest()->results()->where('medicine_id', $cetirizine->id)->firstOrFail();
        $this->assertSame(1500, $afterSend->outstanding);
        $this->assertSame(0, $afterSend->recommended);
        $this->post(route('purchase.transition', $secondOrder), ['action' => 'send'])->assertRedirect()->assertSessionHasErrors('action');
        $this->assertDatabaseHas('purchase_orders', ['id' => $secondOrder->id, 'status' => 'approved', 'sent_at' => null]);
        $this->flushSession();

        // 2) Post receipt of 150 Strip (= 1.500 Tablet) -> Rekomendasi, Min-Max, Dashboard, Alerts, Reports ALL update IMMEDIATELY!
        $this->post(route('inventory.draft'), [
            'token' => (string) Str::uuid(),
            'type' => 'receipt',
            'medicine_id' => $cetirizine->id,
            'unit_id' => $strip->id,
            'quantity' => 150,
            'reference' => 'FAK-SYNC-1',
            'supplier_id' => $sup->id,
            'purchase_line_id' => $line->id,
            'batch_number' => 'B-SYNC-32',
            'expires_on' => today()->addYear()->toDateString(),
            'eligibility' => 'eligible',
            'post_now' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $afterReceipt = $analysis->latest()->results()->where('medicine_id', $cetirizine->id)->firstOrFail();
        $this->assertSame(1500, $afterReceipt->available);
        $this->assertSame(0, $afterReceipt->outstanding);
        $this->assertSame('overstock', $afterReceipt->stock_status);
        $this->assertSame(0, $afterReceipt->recommended);
        $this->assertFalse($analysis->stale($analysis->latest()));

        // Verify /analisis/rekomendasi, /analisis/min-max, /laporan?type=recommendation all show 1.500 & Stok berlebih!
        $this->getJson(route('analysis.index', ['mode' => 'rekomendasi', 'dt' => 1, 'search' => ['value' => 'Cetirizine']]))
            ->assertOk()
            ->assertJsonPath('data.0.1', '1.500')
            ->assertJsonPath('data.0.2', '0')
            ->assertJsonPath('data.0.7', '0');

        $this->getJson(route('reports', ['dt' => 1, 'type' => 'recommendation', 'medicine' => $cetirizine->id]))
            ->assertOk()
            ->assertJsonPath('data.0.3', 'Stok berlebih');

        // 3) Post an issue of 20 Tablet -> AS immediately drops to 1.480 across all pages!
        $this->post(route('inventory.draft'), [
            'token' => (string) Str::uuid(),
            'type' => 'issue',
            'medicine_id' => $cetirizine->id,
            'unit_id' => $tab->id,
            'quantity' => 20,
            'reference' => 'OUT-SYNC-1',
            'post_now' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $afterIssue = $analysis->latest()->results()->where('medicine_id', $cetirizine->id)->firstOrFail();
        $this->assertSame(1480, $afterIssue->available);
        $this->assertFalse($analysis->stale($analysis->latest()));
    }
}
