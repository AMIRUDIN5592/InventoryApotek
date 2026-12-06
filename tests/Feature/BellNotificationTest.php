<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Medicine;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\InventoryAnalysis;
use App\Services\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BellNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_topbar_bell_displays_alert_count_and_links_for_each_category(): void
    {
        $actor = User::query()->where('username', 'simulasi')->firstOrFail();

        $cat = Category::create(['code' => 'BELL-C', 'name' => 'Analgesik']);
        $unit = Unit::create(['code' => 'BELL-U', 'name' => 'Tablet']);
        $sup = Supplier::create(['code' => 'BELL-S', 'name' => 'PBF Lonceng']);

        $stockoutMed = Medicine::create([
            'code' => 'BELL-1', 'name' => 'Obat Kosong', 'form' => 'Tablet',
            'category_id' => $cat->id, 'unit_id' => $unit->id, 'supplier_id' => $sup->id,
            'coverage_from' => today()->subDays(45),
        ]);
        $expiringMed = Medicine::create([
            'code' => 'BELL-2', 'name' => 'Obat Mendekati ED', 'form' => 'Tablet',
            'category_id' => $cat->id, 'unit_id' => $unit->id, 'supplier_id' => $sup->id,
            'coverage_from' => today()->subDays(45),
        ]);

        $batch = $expiringMed->batches()->create([
            'number' => 'ED-01', 'expires_on' => today()->addDays(15), 'received_at' => today()->subDays(50),
        ]);
        $ledger = app(StockLedger::class);
        $ledger->apply($ledger->direct('opening', $actor->id, 'BELL-OPEN', 'Saldo awal'), $batch, 500, $unit->id, 1);

        // Give stockoutMed some historical usage so it classifies as stockout, and expiringMed stays overstock + expiry alert
        $emptyBatch = $stockoutMed->batches()->create([
            'number' => 'EMPTY-01', 'expires_on' => today()->addDays(180), 'received_at' => today()->subDays(50),
        ]);
        $ledger->apply($ledger->direct('opening', $actor->id, 'BELL-OPEN-2', 'Saldo awal'), $emptyBatch, 10, $unit->id, 1);
        $ledger->apply($ledger->direct('issue', $actor->id, 'BELL-OUT-1', 'Pemakaian'), $emptyBatch, -10, $unit->id, 1);

        app(InventoryAnalysis::class)->run($actor->id, 'Uji lonceng notifikasi');

        // Verify on a non-dashboard page (Master data) so we know the bell works globally across <x-layout>
        $response = $this->actingAs($actor)->get(route('master.index'));

        $response->assertOk()
            ->assertSee('data-notif-toggle', false)
            ->assertSee('notif-badge', false)
            ->assertSee('Ringkasan peringatan')
            ->assertSee('Stok perlu tindakan')
            ->assertSee('Stok berlebih')
            ->assertSee('Akan kedaluwarsa')
            ->assertSee(e(route('alerts', ['kind' => 'stock'])), false)
            ->assertSee(e(route('analysis.index', ['mode' => 'min-max', 'status' => 'overstock'])), false)
            ->assertSee(e(route('alerts', ['kind' => 'expiry'])), false);
    }
}
