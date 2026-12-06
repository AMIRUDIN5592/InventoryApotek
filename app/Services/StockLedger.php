<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Movement;
use App\Models\MovementLine;
use App\Models\Opname;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Buku besar persediaan (Stock Ledger) yang menjamin integritas mutasi stok:
 * alokasi pengeluaran FEFO (First Expired First Out), konversi satuan kemasan,
 * validasi penerimaan PO, pembalikan transaksi (reversal), perubahan kelayakan batch, dan persetujuan stock opname.
 */
final class StockLedger
{
    /**
     * Menghitung pratinjau konversi satuan dasar dan simulasi alokasi batch FEFO sebelum draft diposting.
     *
     * @param  array<string, mixed>  $data
     * @return array{factor: int, quantity: int, allocations: array<int, array{id: int, number: string, expires_on: string, quantity: int}>}
     */
    public function preview(Medicine $medicine, array $data, string $type): array
    {
        $factor = $this->factor($medicine, (int) $data['unit_id']);
        $quantity = (int) $data['quantity'] * $factor;
        $this->require($quantity > 0 && $quantity <= 1_000_000_000, 'quantity', 'Jumlah dalam satuan dasar melebihi batas.');
        if ($type !== 'issue') {
            return ['factor' => $factor, 'quantity' => $quantity, 'allocations' => []];
        }

        $allocations = [];
        $remaining = $quantity;
        $batches = $medicine->batches()->where('status', 'eligible')->where('expires_on', '>=', today()->addDay()->toDateString())
            ->where('balance', '>', 0)->orderBy('expires_on')->orderBy('received_at')->orderBy('id')->get();
        foreach ($batches as $batch) {
            $take = min($remaining, $batch->balance);
            $allocations[] = ['id' => $batch->id, 'number' => $batch->number, 'expires_on' => $batch->expires_on->toDateString(), 'quantity' => $take];
            $remaining -= $take;
            if ($remaining === 0) {
                break;
            }
        }
        $this->require($remaining === 0, 'quantity', 'Persediaan layak tidak mencukupi untuk permintaan ini.');

        return compact('factor', 'quantity', 'allocations');
    }

    /**
     * Memposting dokumen draft mutasi secara atomik & idempoten dengan row-level locking
     * agar saldo batch, alokasi FEFO, dan penerimaan PO tetap konsisten.
     */
    public function post(Movement $draft, int $actor): Movement
    {
        return DB::transaction(function () use ($draft, $actor): Movement {
            $movement = Movement::query()->lockForUpdate()->findOrFail($draft->id);
            if ($movement->status === 'posted') {
                return $movement;
            }
            $this->require($movement->status === 'draft', 'movement', 'Dokumen sudah dibatalkan.');
            $data = $movement->draft;
            $medicine = Medicine::query()->lockForUpdate()->findOrFail($data['medicine_id']);
            $this->require($medicine->active, 'medicine_id', 'Obat sudah dinonaktifkan.');
            $preview = $this->preview($medicine, $data, $movement->type);
            $this->require($preview == $data['preview'], 'quantity', 'Alokasi atau konversi berubah. Perbarui pratinjau sebelum memposting.');
            $movement->fill(['status' => 'posted', 'posted_by' => $actor, 'occurred_at' => now()])->save();
            if (in_array($movement->type, ['receipt', 'opening'], true)) {
                $this->receive($movement, $medicine, $data, $preview);
            } elseif ($movement->type === 'issue') {
                foreach ($preview['allocations'] as $allocation) {
                    $batch = Batch::query()->lockForUpdate()->findOrFail($allocation['id']);
                    $this->apply($movement, $batch, -$allocation['quantity'], $data['unit_id'], $preview['factor']);
                }
            } else {
                $batch = $medicine->batches()->lockForUpdate()->findOrFail($data['batch_id']);
                $this->require($movement->type !== 'return' || $movement->supplier_id !== null, 'supplier_id', 'Pilih distributor tujuan retur.');
                $this->apply($movement, $batch, -$preview['quantity'], $data['unit_id'], $preview['factor']);
            }

            $this->changed($medicine, 'posting', 'movements:'.$movement->id, ['type' => $movement->type], $actor);

            return $movement;
        }, 5);
    }

    /**
     * Memproses mutasi masuk (`receipt` / `opening`): membuat/memvalidasi batch, memperbarui progres PO,
     * mencegah duplikasi faktur melalui `receipt_key`, dan mencatat baris ledger.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $preview
     */
    private function receive(Movement $movement, Medicine $medicine, array $data, array $preview): void
    {
        if ($movement->type === 'opening') {
            $this->require($medicine->coverage_from === null, 'medicine_id', 'Saldo awal hanya dapat dicatat sebelum cakupan histori dikonfirmasi.');
        } else {
            $supplier = Supplier::query()->find($movement->supplier_id);
            $this->require($supplier?->active === true, 'supplier_id', 'Distributor penerimaan harus aktif.');
        }
        $status = $data['eligibility'] ?? 'eligible';
        $this->require($status !== 'eligible' || $data['expires_on'] > today()->toDateString(), 'expires_on', 'Batch pada atau melewati tanggal kedaluwarsa harus dikarantina.');
        $batch = $medicine->batches()->where('number', $data['batch_number'])->lockForUpdate()->first();
        if ($batch) {
            $this->require($batch->expires_on->toDateString() === $data['expires_on'], 'expires_on', 'Nomor batch memiliki tanggal kedaluwarsa berbeda.');
            $this->require($batch->status === $status, 'eligibility', 'Status penerimaan harus sama dengan kelayakan batch yang tercatat.');
        } else {
            $batch = $medicine->batches()->create([
                'number' => $data['batch_number'], 'expires_on' => $data['expires_on'], 'status' => $status,
                'received_at' => $movement->occurred_at, 'balance' => 0,
            ]);
            DB::table('batch_events')->insert([
                'batch_id' => $batch->id, 'user_id' => $movement->posted_by, 'status' => $status,
                'effective_at' => $movement->occurred_at->format('Y-m-d H:i:s.u'), 'reason' => 'Status saat penerimaan',
            ]);
        }

        $line = isset($data['purchase_line_id']) ? PurchaseLine::query()->findOrFail($data['purchase_line_id']) : null;
        if ($line) {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($line->purchase_order_id);
            $line->refresh();
            $this->require($movement->type === 'receipt' && $line->medicine_id === $medicine->id
                && $movement->supplier_id === $order->supplier_id && in_array($order->status, ['sent', 'partial'], true),
                'purchase_line_id', 'Baris PO, obat, atau distributor tidak sesuai dengan pesanan aktif.');
            $this->require($preview['quantity'] <= $line->quantity - $line->received, 'quantity', 'Jumlah melebihi sisa pesanan.');
            $line->received += $preview['quantity'];
            $line->first_received_at ??= $movement->occurred_at;
            $line->completed_at = $line->received === $line->quantity ? $movement->occurred_at : null;
            $line->save();
            $order->update(['status' => $order->lines()->whereColumn('received', '<', 'quantity')->exists() ? 'partial' : 'completed']);
        }

        $receiptKey = hash('sha256', implode('|', [$movement->type, $movement->supplier_id, Str::lower($movement->reference), $medicine->id, Str::lower($batch->number)]));
        $this->require(! Movement::query()->where('receipt_key', $receiptKey)->exists(), 'reference', 'Faktur, obat, dan batch ini sudah diposting.');
        $movement->update(['receipt_key' => $receiptKey]);
        $this->apply($movement, $batch, $preview['quantity'], $data['unit_id'], $preview['factor'], $line?->id);
    }

    /**
     * Menerapkan perubahan saldo (`delta`) pada satu batch dan membuat baris `MovementLine` yang immutable.
     */
    public function apply(Movement $movement, Batch $batch, int $delta, int $unit, int $factor, ?int $purchaseLine = null): MovementLine
    {
        $before = $batch->balance;
        $after = $before + $delta;
        $this->require($after >= 0 && $after <= 2_000_000_000, 'quantity', 'Mutasi akan menghasilkan saldo di luar batas yang diizinkan.');
        $batch->update(['balance' => $after]);

        return $movement->lines()->create([
            'medicine_id' => $batch->medicine_id, 'batch_id' => $batch->id, 'purchase_line_id' => $purchaseLine,
            'delta' => $delta, 'balance_before' => $before, 'balance_after' => $after, 'unit_id' => $unit, 'factor' => $factor,
        ]);
    }

    /**
     * Membalikkan dokumen mutasi yang sudah diposting dengan menerbitkan dokumen `reversal` baru
     * (menjaga jejak audit), mengarantina batch hasil pembalikan pengeluaran, serta memulihkan sisa PO bila terkait.
     */
    public function reverse(Movement $original, int $actor, string $reason): void
    {
        DB::transaction(function () use ($original, $actor, $reason): void {
            $original = Movement::query()->lockForUpdate()->findOrFail($original->id);
            $this->require($original->status === 'posted' && $original->type !== 'reversal' && ! $original->reversal()->exists(),
                'reason', 'Dokumen tidak dapat dibalik atau sudah pernah dibalik.');
            $lines = $original->lines()->orderBy('medicine_id')->orderBy('batch_id')->get();
            $medicines = Medicine::query()->whereIn('id', $lines->pluck('medicine_id'))->orderBy('id')->lockForUpdate()->get();
            $reversal = $this->direct('reversal', $actor, 'REV-'.$original->id, $reason, $original->id);
            foreach ($lines as $line) {
                $batch = Batch::query()->lockForUpdate()->findOrFail($line->batch_id);
                if ($original->type === 'issue') {
                    $this->setStatus($batch, 'quarantine', $actor, 'Pembalikan pengeluaran: '.$reason);
                }
                $this->apply($reversal, $batch, -$line->delta, $line->unit_id, $line->factor, $line->purchase_line_id);
                if ($line->purchase_line_id) {
                    $purchaseLine = PurchaseLine::query()->findOrFail($line->purchase_line_id);
                    $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchaseLine->purchase_order_id);
                    $purchaseLine->refresh();
                    $purchaseLine->received -= $line->delta;
                    $receipts = MovementLine::query()->where('purchase_line_id', $purchaseLine->id)
                        ->where('delta', '>', 0)->whereHas('movement', fn ($query) => $query->whereDoesntHave('reversal'))->with('movement')->get();
                    $purchaseLine->first_received_at = $receipts->min(fn ($receipt) => $receipt->movement->occurred_at);
                    $purchaseLine->completed_at = null;
                    $purchaseLine->save();
                    if ($order->status !== 'cancelled') {
                        $order->update(['status' => $order->lines()->where('received', '>', 0)->exists() ? 'partial' : 'sent']);
                    }
                }
            }
            foreach ($medicines as $medicine) {
                $this->changed($medicine, 'reversal', 'movements:'.$original->id, ['reversal_id' => $reversal->id, 'reason' => $reason], $actor);
            }
        }, 5);
    }

    /**
     * Memperbarui status kelayakan batch (`eligible`, `quarantine`, `damaged`, `blocked`) dan mencatat histori eventnya.
     */
    public function changeBatch(Batch $batch, string $status, int $actor, string $reason): void
    {
        DB::transaction(function () use ($batch, $status, $actor, $reason): void {
            $medicine = Medicine::query()->lockForUpdate()->findOrFail($batch->medicine_id);
            $batch = Batch::query()->lockForUpdate()->findOrFail($batch->id);
            $this->require($status !== 'eligible' || $batch->expires_on->isAfter(today()), 'status', 'Batch pada atau melewati tanggal kedaluwarsa tidak dapat dilayakkan.');
            $this->setStatus($batch, $status, $actor, $reason);
            $this->changed($medicine, 'batch.status', 'batches:'.$batch->id, compact('status', 'reason'), $actor);
        }, 5);
    }

    /**
     * Menyimpan perubahan status kelayakan batch beserta entri kronologis di tabel `batch_events`.
     */
    private function setStatus(Batch $batch, string $status, int $actor, string $reason): void
    {
        $batch->update(['status' => $status]);
        DB::table('batch_events')->insert([
            'batch_id' => $batch->id, 'user_id' => $actor, 'status' => $status,
            'effective_at' => now()->format('Y-m-d H:i:s.u'), 'reason' => Str::limit($reason, 500, ''),
        ]);
    }

    /**
     * Menyetujui sesi stock opname: memverifikasi tidak ada mutasi setelah cutoff, lalu memposting
     * dokumen penyesuaian (`adjustment`) untuk setiap batch yang berselisih.
     */
    public function approveOpname(Opname $opname, int $actor, string $reason): void
    {
        DB::transaction(function () use ($opname, $actor, $reason): void {
            $opname = Opname::query()->lockForUpdate()->findOrFail($opname->id);
            if ($opname->status === 'posted') {
                return;
            }
            $this->require($opname->status === 'pending', 'reason', 'Sesi sudah diputuskan.');
            $lines = $opname->lines()->with('batch')->get();
            $medicines = Medicine::query()->whereIn('id', $lines->pluck('batch.medicine_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $movement = $this->direct('adjustment', $actor, $opname->number, $reason);
            foreach ($lines as $line) {
                $batch = Batch::query()->lockForUpdate()->findOrFail($line->batch_id);
                $lastLine = (int) MovementLine::query()->where('batch_id', $batch->id)->max('id');
                $this->require($lastLine === $line->last_line_id && $batch->balance === $line->system_balance,
                    'reason', 'Mutasi terjadi setelah cutoff pada batch '.$batch->number.'. Tolak sesi dan lakukan penghitungan ulang.');
                $delta = $line->physical_balance - $line->system_balance;
                if ($delta !== 0) {
                    $this->apply($movement, $batch, $delta, $medicines[$batch->medicine_id]->unit_id, 1);
                }
            }
            $opname->update(['status' => 'posted', 'approved_by' => $actor, 'movement_id' => $movement->id, 'decision' => $reason]);
            foreach ($medicines as $medicine) {
                $this->changed($medicine, 'opname.approve', 'opnames:'.$opname->id, ['reason' => $reason], $actor);
            }
        }, 5);
    }

    /**
     * Membuat dokumen mutasi yang langsung berstatus `posted` (digunakan untuk opname, pembalikan, atau inisialisasi).
     */
    public function direct(string $type, int $actor, string $reference, string $reason, ?int $original = null): Movement
    {
        return Movement::create([
            'token' => (string) Str::uuid(), 'type' => $type, 'status' => 'posted', 'reference' => $reference,
            'user_id' => $actor, 'posted_by' => $actor, 'occurred_at' => now(), 'reason' => $reason, 'reverses_id' => $original,
        ]);
    }

    /**
     * Menandai revisi data obat berubah, mencatat log audit, dan memperbarui peringatan dini obat terkait.
     *
     * @param  array<string, mixed>  $details
     */
    public function changed(Medicine $medicine, string $event, string $subject, array $details, int $actor): void
    {
        $medicine->increment('revision');
        Audit::record($event, $subject, $details, $actor);
        app(InventoryAnalysis::class)->refreshAlerts($medicine);
    }

    /**
     * Mencari faktor konversi satuan input terhadap satuan dasar obat (1 jika sudah satuan dasar).
     */
    private function factor(Medicine $medicine, int $unit): int
    {
        if ($unit === $medicine->unit_id) {
            return 1;
        }
        $factor = (int) $medicine->conversions()->where('units.id', $unit)->where('units.active', true)->value('medicine_units.factor');
        $this->require($factor > 0, 'unit_id', 'Satuan tidak memiliki konversi aktif untuk obat ini.');

        return $factor;
    }

    /**
     * Helper validasi aturan domain: melempar `ValidationException` jika kondisi tidak terpenuhi.
     */
    private function require(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
