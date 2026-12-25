<?php

namespace Tests\Feature;

use App\Models\AnalysisRun;
use App\Models\Batch;
use App\Models\Category;
use App\Models\InventoryAlert;
use App\Models\Medicine;
use App\Models\Movement;
use App\Models\Opname;
use App\Models\Parameter;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\InventoryAnalysis;
use App\Services\StockLedger;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class InventoryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || config('database.connections.sqlite.url')) {
            throw new RuntimeException('Pengujian ini wajib memakai SQLite in-memory yang terisolasi.');
        }
    }

    public function test_inactive_user_cannot_log_in_or_read_a_work_page(): void
    {
        $user = User::factory()->create(['roles' => ['clerk'], 'active' => false]);
        $this->from(route('login'))->post(route('login.submit'), ['identity' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('login'))->assertSessionHasErrors('identity');
        $this->assertGuest();
        $this->actingAs($user)->get(route('inventory.index'))->assertRedirect(route('login'));
    }

    public function test_clerk_cannot_change_parameter_or_approve_purchase_order(): void
    {
        $clerk = User::factory()->create(['roles' => ['clerk']]);
        $medicine = $this->medicine();
        $order = $this->order($medicine, $clerk, 'draft');
        $parameter = Parameter::current();

        $this->actingAs($clerk)->post(route('settings.approve', $parameter))->assertForbidden();
        $this->post(route('settings.store'), ['period' => 60])->assertForbidden();
        $this->post(route('purchase.transition', $order), ['action' => 'approve'])->assertForbidden();
        self::assertSame('draft', $order->refresh()->status);
        $this->assertDatabaseCount('parameters', 1);
    }

    public function test_fefo_posting_splits_the_issue_and_retries_are_idempotent(): void
    {
        $clerk = User::factory()->create(['roles' => ['clerk']]);
        $medicine = $this->medicine();
        $first = $this->batch($medicine, $clerk, 20, 30);
        $second = $this->batch($medicine, $clerk, 30, 90);
        $third = $this->batch($medicine, $clerk, 50, 180);
        $this->batch($medicine, $clerk, 70, 0);
        $this->batch($medicine, $clerk, 40, 1, 'quarantine');
        $payload = $this->payload($medicine, 'issue', 35);

        $this->actingAs($clerk)->post(route('inventory.draft'), $payload)->assertRedirect();
        $movement = Movement::where('token', $payload['token'])->firstOrFail();
        $this->post(route('inventory.transition', $movement), ['action' => 'post'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('inventory.transition', $movement), ['action' => 'post'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('inventory.draft'), $payload)->assertRedirect(route('inventory.show', $movement));

        self::assertSame([0, 15, 50], [$first->refresh()->balance, $second->refresh()->balance, $third->refresh()->balance]);
        self::assertSame([-20, -15], $movement->lines()->orderBy('id')->pluck('delta')->all());
        $this->get(route('inventory.show', $movement))->assertOk()->assertSee($first->number);
    }

    public function test_stale_issue_draft_cannot_post_after_another_draft_consumes_the_same_stock(): void
    {
        $clerk = User::factory()->create(['roles' => ['clerk']]);
        $medicine = $this->medicine();
        $batch = $this->batch($medicine, $clerk, 10, 30);
        $first = $this->payload($medicine, 'issue', 7);
        $second = $this->payload($medicine, 'issue', 7);

        $this->actingAs($clerk)->post(route('inventory.draft'), $first)->assertSessionHasNoErrors();
        $this->post(route('inventory.draft'), $second)->assertSessionHasNoErrors();
        $one = Movement::where('token', $first['token'])->firstOrFail();
        $two = Movement::where('token', $second['token'])->firstOrFail();
        $this->post(route('inventory.transition', $one), ['action' => 'post'])->assertSessionHasNoErrors();
        $this->post(route('inventory.transition', $two), ['action' => 'post'])->assertSessionHasErrors('quantity');

        self::assertSame(3, $batch->refresh()->balance);
        self::assertSame('draft', $two->refresh()->status);
        self::assertSame(0, $two->lines()->count());
    }

    public function test_edit_keeps_the_same_movement_and_prevents_posting_from_a_stale_preview(): void
    {
        $clerk = User::factory()->create(['roles' => ['clerk']]);
        $medicine = $this->medicine();
        $batch = $this->batch($medicine, $clerk, 40, 100);
        $payload = $this->payload($medicine, 'issue', 2);
        $this->actingAs($clerk)->post(route('inventory.draft'), $payload)->assertRedirect();
        $movement = Movement::query()->where('token', $payload['token'])->firstOrFail();
        $detail = route('inventory.show', $movement);
        $edit = array_replace($payload, ['draft_version' => $movement->token, 'quantity' => 3]);

        $otherClerk = User::factory()->create(['roles' => ['clerk']]);
        $this->actingAs($otherClerk)->patch(route('inventory.update-draft', $movement), $edit)->assertForbidden();
        $this->actingAs($clerk)->get(route('inventory.form', ['from_draft' => $movement->id]))
            ->assertOk()->assertSee(route('inventory.update-draft', $movement));
        $this->patch(route('inventory.update-draft', $movement), $edit)
            ->assertRedirect($detail)->assertSessionHasNoErrors();

        $this->assertDatabaseCount('movements', 2);
        $this->assertSame(3, (int) $movement->refresh()->draft['quantity']);
        $this->from($detail)->post(route('inventory.transition', $movement), [
            'action' => 'post', 'draft_version' => $movement->token,
        ])->assertRedirect($detail)->assertSessionHasErrors('movement');
        $this->from($detail)->post(route('inventory.transition', $movement), ['action' => 'post'])
            ->assertRedirect($detail)->assertSessionHasErrors('movement');
        $this->assertSame(40, $batch->refresh()->balance);

        $this->post(route('inventory.transition', $movement), [
            'action' => 'post', 'draft_version' => $movement->draft['version'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(37, $batch->refresh()->balance);
        $this->assertDatabaseHas('movement_lines', ['movement_id' => $movement->id, 'delta' => -3]);
    }

    public function test_partial_receipt_reduces_outstanding_and_cancellation_preserves_ledger(): void
    {
        $actor = User::factory()->create(['roles' => ['clerk', 'pharmacist']]);
        $medicine = $this->medicine();
        $order = $this->order($medicine, $actor, 'sent');
        $line = $order->lines()->firstOrFail();
        $payload = $this->payload($medicine, 'receipt', 40) + [
            'supplier_id' => $order->supplier_id, 'batch_number' => 'BATCH-40', 'expires_on' => today()->addDays(90)->toDateString(),
            'purchase_line_id' => $line->id, 'eligibility' => 'eligible',
        ];

        $this->actingAs($actor)->post(route('inventory.draft'), $payload)->assertSessionHasNoErrors();
        $movement = Movement::where('token', $payload['token'])->firstOrFail();
        $this->post(route('inventory.transition', $movement), ['action' => 'post'])->assertSessionHasNoErrors();
        self::assertSame('partial', $order->refresh()->status);
        self::assertSame(60, app(InventoryAnalysis::class)->outstanding($medicine));

        $this->post(route('purchase.transition', $order), ['action' => 'cancel', 'reason' => 'Sisa dibatalkan oleh distributor'])
            ->assertSessionHasNoErrors();
        self::assertSame('cancelled', $order->refresh()->status);
        self::assertSame(0, app(InventoryAnalysis::class)->outstanding($medicine));
        self::assertSame(40, $line->refresh()->received);
        $this->assertDatabaseHas('batches', ['number' => 'BATCH-40', 'balance' => 40]);
        $this->assertDatabaseHas('movement_lines', ['movement_id' => $movement->id, 'delta' => 40, 'purchase_line_id' => $line->id]);
    }

    public function test_opname_adjustment_leaves_customer_usage_unchanged(): void
    {
        $actor = User::factory()->create(['roles' => ['clerk', 'pharmacist']]);
        $medicine = $this->medicine();
        $batch = $this->batch($medicine, $actor, 50, 90);
        $this->actingAs($actor)->post(route('opname.store'), ['reason' => 'Penghitungan rak', 'lines' => [
            ['batch_id' => $batch->id, 'physical' => 47],
        ]])->assertSessionHasNoErrors();
        $opname = Opname::firstOrFail();
        self::assertSame(50, $batch->refresh()->balance);
        $this->post(route('opname.decide', $opname), ['action' => 'approve', 'reason' => 'Hasil hitung dikonfirmasi'])->assertSessionHasNoErrors();

        self::assertSame(47, $batch->refresh()->balance);
        self::assertSame(-3, $opname->refresh()->movement->lines()->value('delta'));
        $result = app(InventoryAnalysis::class)->calculate($medicine->refresh(), Parameter::current(), CarbonImmutable::today());
        self::assertSame(0, $result['metrics']['minmax']['usage']);
    }

    public function test_receipt_and_issue_on_same_day_count_as_one_available_day(): void
    {
        $actor = User::factory()->create(['roles' => ['clerk']]);
        $medicine = $this->medicine();
        $this->batch($medicine, $actor, 10, 90);
        $payload = $this->payload($medicine, 'issue', 10);

        $this->actingAs($actor)->post(route('inventory.draft'), $payload)->assertSessionHasNoErrors();
        $movement = Movement::where('token', $payload['token'])->firstOrFail();
        $this->post(route('inventory.transition', $movement), ['action' => 'post'])->assertSessionHasNoErrors();
        $result = app(InventoryAnalysis::class)->calculate($medicine->refresh(), Parameter::current(), CarbonImmutable::today());
        $today = $result['days'][today()->toDateString()];

        self::assertTrue($today['available']);
        self::assertSame([0, 0, 10], [$today['opening'], $today['closing'], $today['issue']]);
        self::assertSame('none', $result['fsn']);
        self::assertSame(10, $result['metrics']['minmax']['usage']);
    }

    public function test_quarantine_requires_apothecary_and_is_excluded_from_available_stock(): void
    {
        $actor = User::factory()->create(['roles' => ['clerk']]);
        $pharmacist = User::factory()->create(['roles' => ['pharmacist']]);
        $medicine = $this->medicine();
        $payload = $this->payload($medicine, 'receipt', 10) + ['supplier_id' => $medicine->supplier_id,
            'batch_number' => 'Q-10', 'expires_on' => today()->toDateString(), 'eligibility' => 'quarantine'];

        $this->actingAs($actor)->post(route('inventory.draft'), $payload)->assertSessionHasNoErrors();
        $movement = Movement::where('token', $payload['token'])->firstOrFail();
        $this->post(route('inventory.transition', $movement), ['action' => 'post'])->assertForbidden();
        $this->actingAs($pharmacist)->post(route('inventory.transition', $movement), ['action' => 'post'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('batches', ['number' => 'Q-10', 'balance' => 10, 'status' => 'quarantine']);
        $result = app(InventoryAnalysis::class)->calculate($medicine->refresh(), Parameter::current(), CarbonImmutable::today());
        self::assertSame(0, $result['available']);
    }

    public function test_snapshots_are_versioned_and_acknowledging_does_not_resolve_an_alert(): void
    {
        $actor = User::factory()->create(['roles' => ['clerk']]);
        $medicine = $this->medicine();
        $this->batch($medicine, $actor, 12, 20);
        $this->actingAs($actor)->post(route('analysis.calculate'))->assertSessionHasNoErrors();
        $first = AnalysisRun::latest('id')->firstOrFail();
        $alert = InventoryAlert::where('kind', 'expiry')->firstOrFail();
        $this->post(route('alerts.ack', $alert))->assertSessionHasNoErrors();
        $this->post(route('analysis.calculate'))->assertSessionHasNoErrors();

        self::assertSame('superseded', $first->refresh()->status);
        self::assertSame(1, $first->results()->count());
        self::assertNotNull($alert->refresh()->acknowledged_at);
        self::assertNull($alert->resolved_at);
        self::assertSame(1, InventoryAlert::where('kind', 'expiry')->count());
        $this->get(route('dashboard'))->assertOk()->assertSee('Dashboard Persediaan');
        $this->get(route('analysis.show', $first->results()->firstOrFail()))->assertOk()->assertSee('Snapshot historis');
    }

    public function test_reversal_recalculates_usage_and_preserves_both_ledger_documents(): void
    {
        $actor = User::factory()->create(['roles' => ['clerk', 'pharmacist']]);
        $medicine = $this->medicine();
        $batch = $this->batch($medicine, $actor, 10, 90);
        $payload = $this->payload($medicine, 'issue', 4);
        $this->actingAs($actor)->post(route('inventory.draft'), $payload)->assertSessionHasNoErrors();
        $original = Movement::where('token', $payload['token'])->firstOrFail();
        $this->post(route('inventory.transition', $original), ['action' => 'post'])->assertSessionHasNoErrors();
        $before = app(InventoryAnalysis::class)->run($actor->id, 'Uji sebelum koreksi');

        $this->post(route('inventory.transition', $original), ['action' => 'reverse', 'reason' => 'Salah pencatatan'])
            ->assertSessionHasNoErrors();
        $after = app(InventoryAnalysis::class)->calculate($medicine->refresh(), Parameter::current(), CarbonImmutable::today());
        self::assertSame(0, $after['metrics']['minmax']['usage']);
        self::assertSame(10, $batch->refresh()->balance);
        self::assertSame('quarantine', $batch->status);
        self::assertSame(-4, $original->lines()->value('delta'));
        self::assertSame(4, $original->reversal->lines()->value('delta'));
        self::assertSame('superseded', $before->refresh()->status);
        $this->post(route('inventory.transition', $original), ['action' => 'reverse', 'reason' => 'Percobaan ulang'])
            ->assertSessionHasErrors('reason');
        self::assertSame(10, $batch->refresh()->balance);
    }

    public function test_opname_rejects_a_post_cutoff_movement_without_adjusting_the_balance(): void
    {
        $actor = User::factory()->create(['roles' => ['clerk', 'pharmacist']]);
        $medicine = $this->medicine();
        $batch = $this->batch($medicine, $actor, 50, 90);
        $this->actingAs($actor)->post(route('opname.store'), ['reason' => 'Hitung stok', 'lines' => [
            ['batch_id' => $batch->id, 'physical' => 47],
        ]])->assertSessionHasNoErrors();
        $opname = Opname::firstOrFail();
        $payload = $this->payload($medicine, 'issue', 2);
        $this->post(route('inventory.draft'), $payload)->assertSessionHasNoErrors();
        $issue = Movement::where('token', $payload['token'])->firstOrFail();
        $this->post(route('inventory.transition', $issue), ['action' => 'post'])->assertSessionHasNoErrors();

        $this->post(route('opname.decide', $opname), ['action' => 'approve', 'reason' => 'Verifikasi'])
            ->assertSessionHasErrors('reason');
        self::assertSame('pending', $opname->refresh()->status);
        self::assertSame(48, $batch->refresh()->balance);
        $this->assertDatabaseMissing('movements', ['type' => 'adjustment']);
    }

    public function test_core_read_routes_render_and_report_export_exports_filtered_stock(): void
    {
        $actor = User::factory()->create(['roles' => ['admin', 'clerk', 'pharmacist']]);
        $medicine = $this->medicine('OBT-QA');
        $this->medicine('OTHER');
        $batch = $this->batch($medicine, $actor, 30, 100);
        $run = app(InventoryAnalysis::class)->run($actor->id, 'QA snapshot');

        $this->actingAs($actor);
        foreach ([
            route('dashboard'), route('master.index'), route('master.form', ['medicines', $medicine->id]), route('users'),
            route('inventory.index'), route('inventory.form'), route('batch.show', $batch), route('batches'),
            route('opname.index'), route('opname.form'), route('purchase.index'), route('purchase.form'),
            route('analysis.index', 'min-max'), route('analysis.index', 'rekomendasi'),
            route('analysis.show', $run->results()->firstOrFail()), route('alerts'), route('settings'), route('audit'),
            route('reports', ['medicine' => $medicine->id]), route('reports', ['type' => 'movement']), route('reports', ['type' => 'minmax']),
        ] as $url) {
            $response = $this->get($url);
            self::assertSame(200, $response->status(), $url);
        }
        $this->get('/analisis/fsn')->assertNotFound();
        $this->get('/analisis/sensitivitas')->assertNotFound();
        $this->get(route('reports', ['type' => 'fsn']))->assertSessionHasErrors('type');
        $this->post(route('settings.store'), [
            'period' => 60,
            'manual_lead' => 4,
            'review_days' => 7,
            'dte_critical' => 30,
            'dte_high' => 60,
            'dte_early' => 90,
            'reason' => 'Penyesuaian parameter Min-Max dan DTE',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('parameters', ['period' => 60, 'reason' => 'Penyesuaian parameter Min-Max dan DTE']);
        $response = $this->get(route('reports.export', ['type' => 'stock', 'medicine' => $medicine->id]))->assertOk()->assertDownload();
        self::assertStringContainsString('OBT-QA', $response->streamedContent());
        self::assertStringNotContainsString('OTHER', $response->streamedContent());
    }

    public function test_report_table_and_csv_follow_the_same_quick_search(): void
    {
        $admin = User::factory()->create(['roles' => ['admin']]);
        $this->medicine('PARACETAMOL');
        $this->medicine('VITAMIN-C');
        $filters = ['type' => 'stock', 'search' => ['value' => ' Paracetamol ']];

        $this->actingAs($admin)->getJson(route('reports', $filters + ['dt' => 1]))
            ->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.0', 'PARACETAMOL');
        $response = $this->get(route('reports.export', $filters))->assertOk()->assertDownload();

        $csv = $response->streamedContent();
        $this->assertStringContainsString('PARACETAMOL', $csv);
        $this->assertStringNotContainsString('VITAMIN-C', $csv);
    }

    public function test_scheduler_catches_up_a_missed_day_and_reuses_a_current_snapshot(): void
    {
        $this->travelTo(now()->addDay()->setTime(18, 30));
        $oldRun = app(InventoryAnalysis::class)->run(null, 'Snapshot sebelumnya');
        $this->travel(2)->days();

        $this->artisan('inventory:analyze', ['--if-due' => true])->assertSuccessful();
        $this->artisan('inventory:analyze', ['--if-due' => true])->assertSuccessful();

        $this->assertDatabaseCount('analysis_runs', 2);
        $this->assertSame('superseded', $oldRun->refresh()->status);
        $this->assertSame(today()->subDay()->toDateString(), app(InventoryAnalysis::class)->latest()->end_on->toDateString());
    }

    private function medicine(string $code = 'OBT-001'): Medicine
    {
        $unit = Unit::firstOrCreate(['code' => 'TAB'], ['name' => 'Tablet']);
        $category = Category::firstOrCreate(['code' => 'TEST'], ['name' => 'Skenario uji']);
        $supplier = Supplier::firstOrCreate(['code' => 'TEST'], ['name' => 'Distributor uji']);
        $medicine = Medicine::create(['name' => 'Obat '.$code, 'code' => $code, 'form' => 'Tablet',
            'category_id' => $category->id, 'unit_id' => $unit->id, 'supplier_id' => $supplier->id, 'coverage_from' => today()->subDays(100)]);
        $medicine->suppliers()->attach($supplier);

        return $medicine->refresh();
    }

    private function batch(Medicine $medicine, User $actor, int $balance, int $dte, string $status = 'eligible'): Batch
    {
        $batch = $medicine->batches()->create([
            'number' => 'QA-'.Str::random(8), 'expires_on' => today()->addDays($dte), 'received_at' => now(),
        ]);
        $ledger = app(StockLedger::class);
        $ledger->apply($ledger->direct('opening', $actor->id, 'QA', 'Saldo awal uji'), $batch, $balance, $medicine->unit_id, 1);
        if ($status !== 'eligible') {
            $ledger->changeBatch($batch, $status, $actor->id, 'Uji batch tidak layak');
        }

        return $batch->refresh();
    }

    private function payload(Medicine $medicine, string $type, int $quantity): array
    {
        return ['token' => (string) Str::uuid(), 'type' => $type, 'reference' => 'QA-'.Str::random(6),
            'medicine_id' => $medicine->id, 'unit_id' => $medicine->unit_id, 'quantity' => $quantity];
    }

    private function order(Medicine $medicine, User $actor, string $status): PurchaseOrder
    {
        $order = PurchaseOrder::create(['number' => 'PO-QA-'.Str::random(6), 'supplier_id' => $medicine->supplier_id,
            'user_id' => $actor->id, 'status' => $status, 'reason' => 'Uji penerimaan parsial',
            'sent_at' => $status === 'sent' ? now()->subDays(2) : null]);
        $order->lines()->create(['medicine_id' => $medicine->id, 'quantity' => 100]);

        return $order;
    }
}
