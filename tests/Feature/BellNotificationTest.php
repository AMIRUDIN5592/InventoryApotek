<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryAlert;
use App\Models\Medicine;
use App\Models\Movement;
use App\Models\Parameter;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\InventoryAnalysis;
use App\Services\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BellNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_topbar_bell_counts_match_exact_filtered_rows_on_each_target_page(): void
    {
        $actor = User::factory()->create(['roles' => ['admin', 'clerk', 'pharmacist']]);

        $cat = Category::create(['code' => 'BELL-C', 'name' => 'Analgesik']);
        $unit = Unit::create(['code' => 'BELL-U', 'name' => 'Tablet']);
        $sup = Supplier::create(['code' => 'BELL-S', 'name' => 'PBF Lonceng']);

        $stockoutMed = Medicine::create([
            'code' => 'BELL-1', 'name' => 'Obat Kosong', 'form' => 'Tablet',
            'category_id' => $cat->id, 'unit_id' => $unit->id, 'supplier_id' => $sup->id,
            'coverage_from' => today()->subDays(90),
        ]);
        $expiringMed = Medicine::create([
            'code' => 'BELL-2', 'name' => 'Obat Mendekati ED', 'form' => 'Tablet',
            'category_id' => $cat->id, 'unit_id' => $unit->id, 'supplier_id' => $sup->id,
            'coverage_from' => today()->subDays(90),
        ]);
        $quarantinedMed = Medicine::create([
            'code' => 'BELL-3', 'name' => 'Obat Karantina', 'form' => 'Tablet',
            'category_id' => $cat->id, 'unit_id' => $unit->id, 'supplier_id' => $sup->id,
            'coverage_from' => today()->subDays(90),
        ]);

        Parameter::current()->update(['manual_lead' => 5]);

        $ledger = app(StockLedger::class);
        $past = today()->subDays(91)->setTime(9, 0);

        // 1) Stockout medicine (urgent)
        $emptyBatch = $stockoutMed->batches()->create([
            'number' => 'EMPTY-01', 'expires_on' => today()->addDays(180), 'received_at' => $past,
        ]);
        $ledger->apply(Movement::create(['type' => 'opening', 'token' => (string) Str::uuid(), 'status' => 'posted', 'reference' => 'BELL-OPEN-1', 'user_id' => $actor->id, 'posted_by' => $actor->id, 'occurred_at' => $past]), $emptyBatch, 10, $unit->id, 1);
        $ledger->apply(Movement::create(['type' => 'issue', 'token' => (string) Str::uuid(), 'status' => 'posted', 'reference' => 'BELL-OUT-1', 'user_id' => $actor->id, 'posted_by' => $actor->id, 'occurred_at' => $past->copy()->addDay()]), $emptyBatch, -10, $unit->id, 1);

        // 2) Overstock + expiring soon medicine
        $expBatch = $expiringMed->batches()->create([
            'number' => 'ED-01', 'expires_on' => today()->addDays(15), 'received_at' => $past,
        ]);
        $ledger->apply(Movement::create(['type' => 'opening', 'token' => (string) Str::uuid(), 'status' => 'posted', 'reference' => 'BELL-OPEN-2', 'user_id' => $actor->id, 'posted_by' => $actor->id, 'occurred_at' => $past]), $expBatch, 500, $unit->id, 1);
        $ledger->apply(Movement::create(['type' => 'issue', 'token' => (string) Str::uuid(), 'status' => 'posted', 'reference' => 'BELL-OUT-2', 'user_id' => $actor->id, 'posted_by' => $actor->id, 'occurred_at' => $past->copy()->addDay()]), $expBatch, -1, $unit->id, 1);

        // 3) Quarantined (blocked, NOT expiring soon) to ensure group=expiring excludes blocked batches
        $qBatch = $quarantinedMed->batches()->create([
            'number' => 'Q-01', 'expires_on' => today()->addDays(200), 'received_at' => $past,
        ]);
        $ledger->apply(Movement::create(['type' => 'opening', 'token' => (string) Str::uuid(), 'status' => 'posted', 'reference' => 'BELL-OPEN-3', 'user_id' => $actor->id, 'posted_by' => $actor->id, 'occurred_at' => $past]), $qBatch, 5, $unit->id, 1);
        $ledger->changeBatch($qBatch, 'quarantine', $actor->id, 'Karantina uji');

        $run = app(InventoryAnalysis::class)->run($actor->id, 'Uji kesesuaian lonceng');

        $expectedUrgent = InventoryAlert::query()
            ->whereNull('resolved_at')
            ->where('kind', 'stock')
            ->whereIn('severity', ['stockout', 'critical', 'low'])
            ->count();
        $expectedOverstock = $run->results()->where('stock_status', 'overstock')->count();
        $expectedExpiry = InventoryAlert::query()
            ->whereNull('resolved_at')
            ->where('kind', 'expiry')
            ->whereIn('severity', ['critical', 'high', 'early', 'expiry', 'expired'])
            ->count();

        $this->assertGreaterThan(0, $expectedUrgent);
        $this->assertGreaterThan(0, $expectedOverstock);
        $this->assertSame(1, $expectedExpiry);

        $this->actingAs($actor);

        // Bell links on any layout page
        $this->get(route('master.index'))
            ->assertOk()
            ->assertSee('data-notif-toggle', false)
            ->assertSee(e(route('alerts', ['kind' => 'stock', 'group' => 'urgent'])), false)
            ->assertSee(e(route('analysis.index', ['mode' => 'min-max', 'status' => 'overstock'])), false)
            ->assertSee(e(route('alerts', ['kind' => 'expiry', 'group' => 'expiring'])), false);

        // 1) Stok perlu tindakan -> exact count match (excludes overstock!)
        $this->getJson(route('alerts', ['dt' => 1, 'kind' => 'stock', 'group' => 'urgent']))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', $expectedUrgent)
            ->assertJsonCount($expectedUrgent, 'data');

        // 2) Stok berlebih -> exact count match
        $this->getJson(route('analysis.index', ['mode' => 'min-max', 'dt' => 1, 'status' => 'overstock']))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', $expectedOverstock)
            ->assertJsonCount($expectedOverstock, 'data');

        // 3) Akan kedaluwarsa -> exact count match (excludes quarantined 'blocked' batch!)
        $this->getJson(route('alerts', ['dt' => 1, 'kind' => 'expiry', 'group' => 'expiring']))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', $expectedExpiry)
            ->assertJsonCount($expectedExpiry, 'data');
    }
}
