<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Medicine;
use App\Models\Movement;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SmarterFlowAndValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_po_receipt_rejects_excess_converted_quantity_at_draft_time_and_supports_one_click_post_now(): void
    {
        $admin = User::query()->where('username', 'admin')->firstOrFail();

        $cat = Category::create(['code' => 'UX-CAT', 'name' => 'Flu']);
        $tab = Unit::create(['code' => 'UX-TAB', 'name' => 'Tablet']);
        $strip = Unit::create(['code' => 'UX-STR', 'name' => 'Strip']);
        $sup = Supplier::create(['code' => 'UX-SUP', 'name' => 'PBF Nusantara']);

        $medicine = Medicine::create([
            'code' => 'UX-001', 'name' => 'Cetirizine', 'form' => 'Tablet',
            'category_id' => $cat->id, 'unit_id' => $tab->id, 'supplier_id' => $sup->id,
        ]);
        $medicine->suppliers()->attach($sup);
        $medicine->conversions()->attach($strip->id, ['factor' => 10]);

        $order = PurchaseOrder::create([
            'number' => 'PO-UX-1', 'supplier_id' => $sup->id, 'user_id' => $admin->id,
            'status' => 'draft', 'reason' => 'Stok kosong',
        ]);
        $line = $order->lines()->create(['medicine_id' => $medicine->id, 'quantity' => 1500]);

        $this->actingAs($admin);

        // 1) One-click Approve & Send on PO
        $this->post(route('purchase.transition', $order), ['action' => 'approve_and_send'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('sent', $order->refresh()->status);
        $this->assertNotNull($order->approved_by);
        $this->assertNotNull($order->sent_at);

        // 2) Form pre-fills remaining PO qty when opened from PO "Catat penerimaan"
        $this->get(route('inventory.form', ['line' => $line->id]))
            ->assertOk()
            ->assertSee('value="1500"', false)
            ->assertSee('PO-UX-1');

        // 3) Submitting 900 Strip (= 9.000 Tablet) against 1.500 Tablet PO is blocked IMMEDIATELY at draft creation
        $this->from(route('inventory.form', ['line' => $line->id]))
            ->post(route('inventory.draft'), [
                'token' => (string) Str::uuid(),
                'type' => 'receipt',
                'medicine_id' => $medicine->id,
                'unit_id' => $strip->id,
                'quantity' => 900,
                'reference' => 'FAK-OVER-1',
                'supplier_id' => $sup->id,
                'purchase_line_id' => $line->id,
                'batch_number' => 'B-UX-1',
                'expires_on' => today()->addYear()->toDateString(),
                'eligibility' => 'eligible',
                'post_now' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0, Movement::query()->count());

        // 4) Submitting 150 Strip (= 1.500 Tablet) with post_now=1 posts immediately and completes PO in 1 step!
        $this->post(route('inventory.draft'), [
            'token' => (string) Str::uuid(),
            'type' => 'receipt',
            'medicine_id' => $medicine->id,
            'unit_id' => $strip->id,
            'quantity' => 150,
            'reference' => 'FAK-OK-1',
            'supplier_id' => $sup->id,
            'purchase_line_id' => $line->id,
            'batch_number' => 'B-UX-1',
            'expires_on' => today()->addYear()->toDateString(),
            'eligibility' => 'eligible',
            'post_now' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $movement = Movement::query()->firstOrFail();
        $this->assertSame('posted', $movement->status);
        $this->assertSame('completed', $order->refresh()->status);
        $this->assertSame(1500, $line->refresh()->received);
        $this->assertDatabaseHas('batches', ['number' => 'B-UX-1', 'balance' => 1500]);
    }
}
