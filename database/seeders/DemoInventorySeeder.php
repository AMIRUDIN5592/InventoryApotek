<?php

namespace Database\Seeders;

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
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Seeder data simulasi lokal: mengisi master satuan, kategori, distributor, 24 obat sintetis,
 * histori mutasi 90 hari, contoh PO, serta snapshot analisis awal Min-Max/FSN.
 */
class DemoInventorySeeder extends Seeder
{
    /**
     * Membangun dataset simulasi lengkap pada instalasi lokal yang belum memiliki data obat.
     */
    public function run(): void
    {
        if (! app()->isLocal() || ! config('inventory.simulation') || Medicine::query()->exists()) {
            throw new RuntimeException('Seeder simulasi hanya dijalankan pada instalasi lokal yang kosong dan berlabel simulasi.');
        }
        $password = Str::random(32);
        $actor = DB::transaction(function () use ($password): User {
            $actor = User::create([
                'username' => 'simulasi',
                'name' => 'Operator Simulasi',
                'email' => 'simulasi@example.test',
                'password' => $password,
                'roles' => ['admin', 'clerk', 'pharmacist'],
                'active' => true,
            ]);
            $units = [];
            foreach (['TAB' => 'Tablet', 'KAP' => 'Kapsul', 'BTL' => 'Botol', 'TUB' => 'Tube', 'BOX' => 'Box', 'STR' => 'Strip'] as $code => $name) {
                $units[$code] = Unit::create(compact('code', 'name'));
            }
            $categories = [];
            foreach (['FLU' => 'Flu & batuk', 'NRY' => 'Analgesik', 'SUP' => 'Vitamin & suplemen', 'CER' => 'Pencernaan', 'TL' => 'Obat luar', 'KRO' => 'Terapi rutin'] as $code => $name) {
                $categories[$code] = Category::create(compact('code', 'name'));
            }
            $supplier = Supplier::create(['code' => 'SIM-PBF', 'name' => 'PBF Sumber Sehat (Simulasi)']);
            $second = Supplier::create(['code' => 'SIM-PBF2', 'name' => 'PBF Medika Nusantara (Simulasi)']);
            Parameter::create(['manual_lead' => 5, 'reason' => 'Asumsi lead time simulasi PRD', 'user_id' => $actor->id,
                'approved_by' => $actor->id, 'approved_at' => now(), 'effective_at' => now()]);
            $products = [
                ['Paracetamol', '500 mg', 'NRY', 'TAB', 'fast', 40, 23], ['Vitamin C', '500 mg', 'SUP', 'TAB', 'slow', 60, 20],
                ['Cetirizine', '10 mg', 'FLU', 'TAB', 'fast', 0, 74], ['Ibuprofen', '200 mg', 'NRY', 'TAB', 'fast', 11, 82],
                ['Antasida DOEN', '', 'CER', 'TAB', 'slow', 26, 61], ['Oralit', '', 'CER', 'BOX', 'nonmoving', 44, 178],
                ['Ambroxol', '30 mg', 'FLU', 'TAB', 'fast', 9, 36], ['CTM', '4 mg', 'FLU', 'TAB', 'slow', 90, 115],
                ['Zinc', '20 mg', 'SUP', 'TAB', 'slow', 85, 145], ['Vitamin B Kompleks', '', 'SUP', 'TAB', 'nonmoving', 43, 182],
                ['Omeprazole', '20 mg', 'CER', 'KAP', 'fast', 124, 161], ['Loperamide', '2 mg', 'CER', 'TAB', 'slow', 21, 109],
                ['Povidone Iodine', '10%', 'TL', 'BTL', 'slow', 33, 180], ['Salep kulit', '10 g', 'TL', 'TUB', 'nonmoving', 23, 77],
                ['Loratadine', '10 mg', 'FLU', 'TAB', 'fast', 66, 173], ['Suplemen zat besi', '', 'SUP', 'TAB', 'fast', 58, 135],
                ['Vitamin D3', '1000 IU', 'SUP', 'KAP', 'fast', 60, 188], ['Asam folat', '400 mcg', 'SUP', 'TAB', 'nonmoving', 43, 138],
                ['Amlodipine', '5 mg', 'KRO', 'TAB', 'fast', 130, 163], ['Metformin', '500 mg', 'KRO', 'TAB', 'fast', 73, 160],
                ['Sirup batuk', '60 ml', 'FLU', 'BTL', 'slow', 19, 108], ['Gel antiseptik', '30 ml', 'TL', 'BTL', 'unknown', 12, 150],
                ['Suplemen mineral', '', 'SUP', 'KAP', 'unknown', 27, 139], ['Larutan kumur', '100 ml', 'TL', 'BTL', 'unknown', 0, 155],
            ];
            $start = today()->subDays(90);
            $ledger = app(StockLedger::class);
            foreach ($products as $index => [$name, $strength, $category, $unit, $class, $target, $dte]) {
                $base = $units[$unit];
                $medicine = Medicine::create([
                    'code' => 'OBT-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT), 'name' => $name, 'strength' => $strength,
                    'category_id' => $categories[$category]->id, 'unit_id' => $base->id, 'form' => $base->name,
                    'supplier_id' => $supplier->id, 'coverage_from' => $class === 'unknown' ? today()->subDays(12) : $start,
                    'coverage_source' => 'Ledger sintetis untuk simulasi metode dan antarmuka.',
                ]);
                $medicine->suppliers()->attach([$supplier->id, $second->id]);
                if ($unit === 'TAB') {
                    $medicine->conversions()->attach([$units['BOX']->id => ['factor' => 100], $units['STR']->id => ['factor' => 10]]);
                }
                $uses = [];
                for ($i = 0; $i < 90; $i++) {
                    if ($class === 'fast' && ($i + $index) % 6 !== 0) {
                        $uses[$i] = $index === 0 ? (count($uses) < 30 ? 15 : 10) : 2 + ($i + $index) % 6;
                    }
                    if ($class === 'slow' && ($i + $index) % 5 === 0) {
                        $uses[$i] = $index === 1 ? (count($uses) < 9 ? 3 : 2) : $i % 3 + 1;
                    }
                }
                $receipts = $index < 21 && $index !== 2 ? 1 : 0;
                $opening = $target + array_sum($uses) - $receipts;
                if ($opening <= 0) {
                    continue;
                }
                $batch = $medicine->batches()->create(['number' => 'TF-'.str_pad((string) ($index + 31), 3, '0', STR_PAD_LEFT),
                    'expires_on' => today()->addDays($dte), 'received_at' => $start->copy()->subDay()->setTime(8, 0)]);
                $entry = $this->entry($actor, 'opening', 'SIM-OPEN-'.($index + 1), $batch->received_at);
                $ledger->apply($entry, $batch, $opening, $base->id, 1);
                foreach ($uses as $i => $qty) {
                    $time = $start->copy()->addDays($i)->setTime(11 + ($index % 4), $index);
                    $entry = $this->entry($actor, 'issue', 'SIM-OUT-'.($index + 1).'-'.$i, $time);
                    $ledger->apply($entry, $batch, -$qty, $base->id, 1);
                }
                if ($receipts) {
                    $time = today()->subDays($index % 7)->setTime(8, 10 + $index);
                    $batch = $medicine->batches()->create(['number' => 'TF-R-'.($index + 1),
                        'expires_on' => today()->addDays($dte + 130), 'received_at' => $time]);
                    $ledger->apply($this->entry($actor, 'receipt', 'SIM-IN-'.($index + 1), $time, $supplier->id), $batch, 1, $base->id, 1);
                }
            }
            $orders = [
                ['OBT-004', 30, 'sent', 3], ['OBT-007', 25, 'sent', 5], ['OBT-014', 40, 'draft', 7],
            ];
            foreach ($orders as $index => [$code, $quantity, $status, $eta]) {
                $medicine = Medicine::where('code', $code)->firstOrFail();
                $order = PurchaseOrder::create(['number' => 'PO-SIM-'.($index + 1), 'supplier_id' => $supplier->id, 'user_id' => $actor->id,
                    'approved_by' => $status === 'sent' ? $actor->id : null, 'status' => $status, 'eta' => today()->addDays($eta),
                    'sent_at' => $status === 'sent' ? now()->subDays(2) : null, 'reason' => 'Contoh pesanan simulasi']);
                $order->lines()->create(['medicine_id' => $medicine->id, 'quantity' => $quantity]);
            }

            return $actor;
        }, 5);
        $access = storage_path('app/private/demo-login.txt');
        $previousMask = umask(0077);
        try {
            if (! is_dir(dirname($access)) && ! mkdir(dirname($access), 0700, true)) {
                throw new RuntimeException('Direktori kredensial simulasi tidak dapat dibuat.');
            }
            if (file_exists($access) && ! chmod($access, 0600)) {
                throw new RuntimeException('Izin berkas kredensial simulasi tidak dapat dibatasi.');
            }
            if (file_put_contents($access, 'URL '.config('app.url')."\nUsername simulasi\nKata sandi ".$password."\n", LOCK_EX) === false) {
                throw new RuntimeException('Kredensial simulasi tidak dapat disimpan.');
            }
        } finally {
            umask($previousMask);
        }
        app(InventoryAnalysis::class)->run($actor->id, 'Inisialisasi data simulasi');
        $this->command?->info('Kredensial demo tersimpan di storage/app/private/demo-login.txt');
    }

    /**
     * Helper pembuat dokumen mutasi sintetis berstatus `posted` untuk keperluan histori simulasi.
     */
    private function entry(User $actor, string $type, string $reference, \DateTimeInterface $time, ?int $supplier = null): Movement
    {
        return Movement::create(['type' => $type, 'token' => (string) Str::uuid(), 'status' => 'posted',
            'reference' => $reference, 'user_id' => $actor->id, 'posted_by' => $actor->id,
            'occurred_at' => $time, 'supplier_id' => $supplier,
        ]);
    }
}
