<?php

namespace Tests\Feature;

use App\Models\AuditLog;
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

class Select2AndRelationalFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_loads_local_select2_assets_across_crud_and_search_pages(): void
    {
        $actor = User::factory()->create(['roles' => ['admin', 'clerk', 'pharmacist']]);

        foreach ([
            route('master.index'),
            route('master.form', 'medicines'),
            route('inventory.index'),
            route('inventory.form'),
            route('batches'),
            route('opname.form'),
            route('purchase.index'),
            route('purchase.form'),
            route('reports'),
            route('audit'),
        ] as $url) {
            $this->actingAs($actor)->get($url)
                ->assertOk()
                ->assertSee('assets/vendor/select2.min.css', false)
                ->assertSee('assets/vendor/jquery.min.js', false)
                ->assertSee('assets/vendor/select2.min.js', false);
        }
    }

    public function test_relational_search_filters_work_for_master_inventory_batches_purchases_and_audit(): void
    {
        $actor = User::factory()->create(['roles' => ['admin', 'clerk', 'pharmacist']]);
        $otherUser = User::factory()->create(['roles' => ['clerk']]);

        $catA = Category::create(['code' => 'CAT-A', 'name' => 'Analgesik']);
        $catB = Category::create(['code' => 'CAT-B', 'name' => 'Vitamin']);
        $unit = Unit::create(['code' => 'TAB', 'name' => 'Tablet']);
        $supA = Supplier::create(['code' => 'SUP-A', 'name' => 'PBF Alpha']);
        $supB = Supplier::create(['code' => 'SUP-B', 'name' => 'PBF Beta']);

        $medA = Medicine::create([
            'code' => 'OBT-A', 'name' => 'Paracetamol', 'form' => 'Tablet',
            'category_id' => $catA->id, 'unit_id' => $unit->id, 'supplier_id' => $supA->id,
        ]);
        $medB = Medicine::create([
            'code' => 'OBT-B', 'name' => 'Vitamin C', 'form' => 'Tablet',
            'category_id' => $catB->id, 'unit_id' => $unit->id, 'supplier_id' => $supB->id,
        ]);

        $batchA = $medA->batches()->create(['number' => 'B-ALPHA', 'expires_on' => today()->addDays(90), 'received_at' => now(), 'balance' => 10]);
        $medB->batches()->create(['number' => 'B-BETA', 'expires_on' => today()->addDays(90), 'received_at' => now(), 'balance' => 10]);

        $movA = Movement::create([
            'token' => (string) Str::uuid(), 'type' => 'receipt', 'status' => 'posted', 'reference' => 'REF-ALPHA',
            'user_id' => $actor->id, 'posted_by' => $actor->id, 'supplier_id' => $supA->id, 'occurred_at' => now(),
        ]);
        $movA->lines()->create([
            'medicine_id' => $medA->id, 'batch_id' => $batchA->id, 'delta' => 10,
            'balance_before' => 0, 'balance_after' => 10, 'unit_id' => $unit->id, 'factor' => 1,
        ]);
        Movement::create([
            'token' => (string) Str::uuid(), 'type' => 'receipt', 'status' => 'posted', 'reference' => 'REF-BETA',
            'user_id' => $actor->id, 'posted_by' => $actor->id, 'supplier_id' => $supB->id, 'occurred_at' => now(),
        ]);

        PurchaseOrder::create([
            'number' => 'PO-ALPHA', 'supplier_id' => $supA->id, 'user_id' => $actor->id, 'status' => 'draft', 'reason' => 'Uji A',
        ]);
        PurchaseOrder::create([
            'number' => 'PO-BETA', 'supplier_id' => $supB->id, 'user_id' => $actor->id, 'status' => 'draft', 'reason' => 'Uji B',
        ]);

        AuditLog::create(['user_id' => $actor->id, 'action' => 'audit.alpha', 'subject' => 'test:1', 'created_at' => now()]);
        AuditLog::create(['user_id' => $otherUser->id, 'action' => 'audit.beta', 'subject' => 'test:2', 'created_at' => now()]);

        $this->actingAs($actor);

        $this->get(route('master.index', ['section' => 'medicines', 'category_id' => $catA->id, 'supplier_id' => $supA->id]))
            ->assertOk()
            ->assertSee('Paracetamol')
            ->assertDontSee('OBT-B');

        $this->get(route('inventory.index', ['medicine' => $medA->id, 'supplier_id' => $supA->id]))
            ->assertOk()
            ->assertSee('REF-ALPHA')
            ->assertDontSee('REF-BETA');

        $this->get(route('batches', ['medicine' => $medA->id]))
            ->assertOk()
            ->assertSee('B-ALPHA')
            ->assertDontSee('B-BETA');

        $this->get(route('purchase.index', ['supplier_id' => $supA->id]))
            ->assertOk()
            ->assertSee('PO-ALPHA')
            ->assertDontSee('PO-BETA');

        $this->get(route('audit', ['user_id' => $otherUser->id]))
            ->assertOk()
            ->assertSee('audit.beta')
            ->assertDontSee('audit.alpha');
    }
}
