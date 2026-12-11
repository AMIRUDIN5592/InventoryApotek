<?php

namespace App\Services;

use App\Models\AnalysisResult;
use App\Models\AnalysisRun;
use App\Models\InventoryAlert;
use App\Models\Medicine;
use App\Models\Parameter;
use App\Models\PurchaseLine;
use Brick\Math\BigRational;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Orkestrator analisis persediaan (Min-Max Stock & FSN Analysis), pengelolaan versi snapshot,
 * perhitungan outstanding PO / lead time historis, serta sinkronisasi peringatan dini (`inventory_alerts`).
 */
final class InventoryAnalysis
{
    /** Identitas versi rumus perhitungan yang tersimpan di metadata snapshot */
    public const FORMULA = 'MM-FSN-1';

    /**
     * @param  StockHistory  $history  Layanan rekonstruksi histori harian dari ledger mutasi
     */
    public function __construct(private StockHistory $history) {}

    /**
     * Menghitung seluruh metrik Min-Max, FSN, rekomendasi, dan risiko batch untuk satu obat pada tanggal akhir tertentu.
     *
     * @param  array<string, mixed>|null  $sources  Sumber data ter-preload (opsional untuk batch processing)
     * @return array<string, mixed>
     */
    public function calculate(Medicine $medicine, Parameter $parameter, CarbonImmutable $end, ?array $sources = null): array
    {
        $start = $end->subDays($parameter->period - 1);
        $history = $this->history->collect($medicine, $start, $end, $sources);
        $days = $history['days'];
        $outstanding = $this->outstanding($medicine);
        $lead = $this->leadTime($medicine, $parameter);
        $validDays = array_filter($days, fn (array $day): bool => $day['valid']);
        $usage = array_column($validDays, 'issue');
        $h = count(array_filter($validDays, fn (array $day): bool => $day['available']));
        $f = count(array_filter($usage, fn (int $qty): bool => $qty > 0));
        $mm = InventoryRules::minMax($usage, $lead['value'], $parameter->review_days, $history['available'], $outstanding, $history['quality']);
        $fsn = InventoryRules::fsn($parameter->period, $h, $f, $parameter->minimum_available, $parameter->fast_threshold, $history['quality']);
        $decision = InventoryRules::recommendation($mm['status'], $fsn['category'], $mm['q'], $outstanding);
        $dnm = $history['last_issue'] ? (int) CarbonImmutable::parse($history['last_issue'])->diffInDays($end->addDay()) : null;
        $earlyLimit = today()->addDays($parameter->dte_early);
        $batchRisk = $history['batches']->where('balance', '>', 0)->filter(fn ($batch): bool => ! $batch->expires_on->isAfter($earlyLimit))->count();
        if ($batchRisk > 0) {
            $decision['reason'] .= ' Periksa '.$batchRisk.' batch dengan risiko kedaluwarsa.';
        }

        return [
            'medicine_id' => $medicine->id, 'revision' => $medicine->revision,
            'stock_status' => $mm['status'], 'fsn' => $fsn['category'], 'available' => $history['available'],
            'outstanding' => $outstanding, 'position' => $mm['position'], 'recommended' => $mm['q'],
            'priority' => $decision['priority'], 'days' => $days,
            'metrics' => [
                'minmax' => $mm, 'fsn' => $fsn, 'decision' => $decision, 'lead' => $lead, 'rs' => 0,
                'dnm' => $dnm, 'last_issue' => $history['last_issue'], 'no_stock_days' => count($validDays) - $h,
                'quality' => $history['quality'], 'formula' => self::FORMULA, 'batch_risk' => $batchRisk,
            ],
        ];
    }

    /**
     * Menjalankan proses pembuatan snapshot analisis baru untuk seluruh obat aktif dengan distributed cache lock
     * agar tidak terjadi eksekusi paralel yang saling menimpa.
     */
    public function run(?int $actor, string $reason, bool $ifDue = false): AnalysisRun
    {
        $lock = Cache::lock('inventory:analysis', 1800);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['analysis' => 'Analisis masih berjalan. Coba kembali setelah proses selesai.']);
        }
        $run = null;
        try {
            if ($ifDue) {
                $latest = $this->latest();
                if ($latest && ! $this->stale($latest)) {
                    return $latest;
                }
            }
            AnalysisRun::query()->where('status', 'running')->update(['status' => 'failed']);
            $parameter = Parameter::current();
            $end = CarbonImmutable::today()->subDay();
            $run = AnalysisRun::create([
                'parameter_id' => $parameter->id, 'user_id' => $actor,
                'start_on' => $end->subDays($parameter->period - 1), 'end_on' => $end, 'reason' => $reason,
            ]);
            Medicine::query()->where('active', true)->chunkById(50, function ($entries) use ($run, $parameter, $end): void {
                DB::transaction(function () use ($entries, $run, $parameter, $end): void {
                    $medicines = Medicine::query()->whereKey($entries->modelKeys())->where('active', true)->orderBy('id')->lockForUpdate()->get();
                    $sources = $this->history->sources($medicines->modelKeys(), $end->subDays($parameter->period - 1), $end);
                    $rows = [];
                    foreach ($medicines as $medicine) {
                        $result = $this->calculate($medicine, $parameter, $end, $sources);
                        $this->refreshAlerts($medicine, $result, $parameter, $sources['batches']->get($medicine->id, collect()));
                        $rows[] = array_replace($result, [
                            'analysis_run_id' => $run->id,
                            'metrics' => json_encode($result['metrics'], JSON_THROW_ON_ERROR),
                            'days' => json_encode($result['days'], JSON_THROW_ON_ERROR),
                        ]);
                    }
                    AnalysisResult::query()->insert($rows);
                }, 5);
            });
            DB::transaction(function () use ($run, $actor, $reason): void {
                AnalysisRun::query()->where('status', 'completed')->update(['status' => 'superseded']);
                $run->update(['status' => 'completed', 'completed_at' => now()]);
                Audit::record('analysis.complete', 'runs:'.$run->id, ['reason' => $reason], $actor);
            });

            return $run;
        } catch (\Throwable $exception) {
            $run?->update(['status' => 'failed']);
            throw $exception;
        } finally {
            $lock->release();
        }
    }

    /**
     * Mengambil snapshot analisis terakhir yang selesai (`completed`).
     */
    public function latest(): ?AnalysisRun
    {
        return AnalysisRun::query()->where('status', 'completed')->latest('id')->first();
    }

    /**
     * Memeriksa apakah satu baris hasil analisis masih mutakhir terhadap revisi obat, parameter aktif, dan tanggal hari ini.
     */
    public function isCurrent(AnalysisResult $result, Medicine $medicine): bool
    {
        $run = $result->run;

        return $medicine->active && $result->medicine_id === $medicine->id && $result->revision === $medicine->revision
            && $run->id === $this->latest()?->id && $run->parameter_id === Parameter::current()->id
            && $run->end_on->toDateString() === today()->subDay()->toDateString()
            && ! AnalysisRun::query()->where('id', '>', $run->id)->whereIn('status', ['running', 'failed'])->exists();
    }

    /**
     * Menentukan apakah sebuah snapshot analisis sudah usang (stale) dan perlu dihitung ulang.
     */
    public function stale(?AnalysisRun $run): bool
    {
        return $run === null || $run->end_on->toDateString() !== today()->subDay()->toDateString()
            || $run->parameter_id !== Parameter::current()->id
            || AnalysisRun::query()->where('id', '>', $run->id)->whereIn('status', ['running', 'failed'])->exists()
            || Medicine::query()->where('active', true)->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('analysis_results')->where('analysis_run_id', $run->id)
                ->whereColumn('medicine_id', 'medicines.id')->whereColumn('analysis_results.revision', 'medicines.revision'))->exists()
            || $run->results()->whereHas('medicine', fn ($query) => $query->where('active', false))->exists();
    }

    /**
     * Menghitung total kuantitas pesanan aktif yang belum diterima (On Order / OO) untuk satu obat.
     */
    public function outstanding(Medicine $medicine): int
    {
        return (int) $this->activeLines($medicine)->sum(DB::raw('quantity - received'));
    }

    /**
     * Query builder baris Purchase Order aktif (`sent`/`partial`) yang masih memiliki sisa penerimaan.
     */
    public function activeLines(Medicine $medicine): Builder
    {
        return PurchaseLine::query()->where('medicine_id', $medicine->id)->whereColumn('received', '<', 'quantity')
            ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', ['sent', 'partial']));
    }

    /**
     * Menyinkronkan daftar peringatan dini (`inventory_alerts`) dan memperbarui baris obat pada snapshot
     * analisis aktif terakhir agar Dashboard, Min-Max, FSN, Rekomendasi, Lonceng, dan Laporan selalu selaras
     * dengan saldo master stok & PO terbaru secara real-time.
     *
     * @param  array<string, mixed>|null  $result
     */
    public function refreshAlerts(Medicine $medicine, ?array $result = null, ?Parameter $parameter = null, ?Collection $batches = null): void
    {
        $fromSingleChange = $result === null;
        $conditions = [];
        if ($medicine->active) {
            $parameter ??= Parameter::current();
            $result ??= $this->calculate($medicine, $parameter, CarbonImmutable::today()->subDay());
            $metrics = $result['metrics'];
            $stock = $result['stock_status'];
            if (in_array($stock, ['stockout', 'critical', 'low', 'overstock'], true)) {
                $conditions['stock:'.$stock] = ['stock', $stock, 'Status persediaan: '.InventoryLabels::label($stock), null];
            }
            if ($metrics['minmax']['reason'] || $metrics['fsn']['reason']) {
                $conditions['quality'] = ['quality', 'review', $metrics['minmax']['reason'] ?? $metrics['fsn']['reason'], null];
            }
            $batches ??= $medicine->batches()->get();
            foreach ($batches->where('balance', '>', 0) as $batch) {
                $days = (int) today()->diffInDays($batch->expires_on, false);
                $severity = InventoryRules::dte($days, $parameter->dte_critical, $parameter->dte_high, $parameter->dte_early);
                if ($severity !== 'normal') {
                    $conditions['expiry:'.$batch->id] = ['expiry', $severity, 'Batch '.$batch->number.' · DTE '.$days.' hari · Tinjauan '.strtolower(InventoryRules::batchPriority($severity, $result['fsn'])), $batch->id];
                }
                if ($batch->status !== 'eligible') {
                    $conditions['batch:'.$batch->id] = ['expiry', 'blocked', 'Batch '.$batch->number.' · '.InventoryLabels::label($batch->status), $batch->id];
                }
            }
        }

        if ($fromSingleChange) {
            $this->syncLatestResult($medicine, $result, $parameter ?? Parameter::current());
        }

        $active = [];
        foreach ($conditions as $key => [$kind, $severity, $message, $batchId]) {
            $key = $medicine->id.':'.$key;
            $alert = InventoryAlert::firstOrNew(['condition_key' => $key]);
            if ($alert->resolved_at || $alert->severity !== $severity) {
                $alert->fill(['acknowledged_at' => null, 'acknowledged_by' => null]);
            }
            $alert->fill(['medicine_id' => $medicine->id, 'batch_id' => $batchId, 'kind' => $kind,
                'severity' => $severity, 'message' => $message, 'resolved_at' => null])->save();
            $active[] = $key;
        }
        InventoryAlert::query()->where('medicine_id', $medicine->id)->whereNull('resolved_at')
            ->whereNotIn('condition_key', $active)->update(['resolved_at' => now()]);
    }

    /**
     * Memperbarui satu baris `AnalysisResult` pada snapshot `completed` terakhir yang masih berlaku hari ini
     * tanpa mengubah snapshot historis (`superseded`).
     *
     * @param  array<string, mixed>|null  $result
     */
    private function syncLatestResult(Medicine $medicine, ?array $result, Parameter $parameter): void
    {
        $latest = $this->latest();
        if (
            $latest === null
            || $latest->parameter_id !== $parameter->id
            || $latest->end_on->toDateString() !== today()->subDay()->toDateString()
        ) {
            return;
        }

        if (! $medicine->active) {
            $existing = AnalysisResult::query()
                ->where('analysis_run_id', $latest->id)
                ->where('medicine_id', $medicine->id)
                ->first();
            if (
                $existing
                && ! PurchaseLine::query()->where('analysis_result_id', $existing->id)->exists()
                && ! $existing->actions()->exists()
            ) {
                $existing->delete();
            }

            return;
        }

        if ($result === null) {
            return;
        }

        AnalysisResult::query()->updateOrCreate(
            ['analysis_run_id' => $latest->id, 'medicine_id' => $medicine->id],
            collect($result)->except('medicine_id')->all(),
        );
        $latest->update(['completed_at' => now()]);
    }

    /**
     * Menentukan nilai lead time obat dari rata-rata durasi pemenuhan PO distributor utama,
     * atau fallback ke parameter `manual_lead` bila belum ada histori penerimaan lengkap.
     *
     * @return array{value: int|string|null, display: float|int|string|null, source: string, samples: int}
     */
    private function leadTime(Medicine $medicine, Parameter $parameter): array
    {
        $lines = $medicine->supplier_id ? PurchaseLine::query()->where('medicine_id', $medicine->id)
            ->whereNotNull('completed_at')->with('purchaseOrder')->whereHas('purchaseOrder', fn ($query) => $query->where('supplier_id', $medicine->supplier_id)->whereNotNull('sent_at'))->get() : collect();
        $days = $lines->map(fn (PurchaseLine $line): int => (int) $line->purchaseOrder->sent_at->copy()->startOfDay()->diffInDays($line->completed_at->copy()->startOfDay(), false))
            ->filter(fn (int $day): bool => $day > 0);
        if ($days->isNotEmpty()) {
            return ['value' => (string) BigRational::ofFraction($days->sum(), $days->count()), 'display' => $days->average(),
                'source' => 'Rata-rata penerimaan lengkap distributor utama', 'samples' => $days->count()];
        }

        return ['value' => $parameter->manual_lead, 'display' => $parameter->manual_lead,
            'source' => $parameter->manual_lead ? 'Parameter manual disetujui' : 'Lead time belum tersedia', 'samples' => 0];
    }
}
