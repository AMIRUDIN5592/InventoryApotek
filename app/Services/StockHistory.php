<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Medicine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Layanan rekonstruksi histori persediaan harian per obat langsung dari ledger mutasi,
 * peristiwa perubahan kelayakan batch (`batch_events`), dan catatan kekosongan data (`history_gaps`).
 */
final class StockHistory
{
    /**
     * Mengambil seluruh data mentah (batch, mutasi terposting, event kelayakan, dan gap histori)
     * secara massal untuk sekumpulan ID obat guna menghindari query N+1.
     *
     * @param  array<int, int>  $medicineIds
     * @return array<string, mixed>
     */
    public function sources(array $medicineIds, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $batches = Batch::query()->whereIn('medicine_id', $medicineIds)->get();
        $movements = DB::table('movement_lines as line')
            ->join('movements as movement', 'movement.id', '=', 'line.movement_id')
            ->leftJoin('movements as reversal', 'reversal.reverses_id', '=', 'movement.id')
            ->whereIn('line.medicine_id', $medicineIds)->where('movement.status', 'posted')
            ->select(['line.id', 'line.batch_id', 'line.delta', 'movement.occurred_at as time', 'movement.type', 'reversal.id as reversed'])
            ->get()->groupBy('batch_id');
        $statuses = DB::table('batch_events')->whereIn('batch_id', $batches->modelKeys())
            ->orderBy('effective_at')->orderBy('id')->get()->groupBy('batch_id');
        $gaps = DB::table('history_gaps')->whereIn('medicine_id', $medicineIds)
            ->whereBetween('day', [$start->toDateString(), $end->toDateString()])->get()->groupBy('medicine_id');

        return ['batches' => $batches->groupBy('medicine_id'), 'movements' => $movements, 'statuses' => $statuses, 'gaps' => $gaps];
    }

    /**
     * Menyusun deret waktu harian (saldo awal, saldo akhir layak, saldo fisik, ketersediaan intrahari,
     * dan pengeluaran layanan) serta memverifikasi rekonsiliasi saldo batch terhadap ledger.
     *
     * @param  array<string, mixed>|null  $sources
     * @return array<string, mixed>
     */
    public function collect(Medicine $medicine, CarbonImmutable $start, CarbonImmutable $end, ?array $sources = null): array
    {
        $sources ??= $this->sources([$medicine->id], $start, $end);
        $batches = $sources['batches']->get($medicine->id, collect());
        $movements = $sources['movements'];
        $statuses = $sources['statuses'];
        $gaps = $sources['gaps']->get($medicine->id, collect())->keyBy('day');

        $coverage = $medicine->coverage_from?->toDateString();
        $startOn = $start->toDateString();
        $endOn = $end->toDateString();
        $today = today()->toDateString();
        $days = [];
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $key = $day->toDateString();
            $days[$key] = [
                'available' => false, 'issue' => 0, 'opening' => 0, 'closing' => 0, 'physical' => 0,
                'valid' => $coverage !== null && $coverage <= $key && ! $gaps->has($key),
            ];
        }
        $available = 0;
        $reconciled = true;
        $lastIssue = null;
        foreach ($batches as $batch) {
            $events = [];
            $ledgerBalance = 0;
            foreach ($movements->get($batch->id, []) as $movement) {
                $date = substr($movement->time, 0, 10);
                $isUsage = $movement->type === 'issue' && $movement->reversed === null;
                if ($isUsage && $date <= $endOn) {
                    $lastIssue = max($lastIssue, $date);
                }
                $events[$date][] = [$movement->time, 1, $movement->id, $movement->delta, null, $isUsage ? -$movement->delta : 0];
                $ledgerBalance += $movement->delta;
            }
            foreach ($statuses->get($batch->id, []) as $status) {
                $events[substr($status->effective_at, 0, 10)][] = [$status->effective_at, 0, $status->id, 0, $status->status, 0];
            }
            ksort($events);
            $reconciled = $reconciled && $ledgerBalance === $batch->balance
                && ($statuses->get($batch->id)?->last()?->status ?? 'eligible') === $batch->status;
            $expiry = $batch->expires_on->toDateString();
            if ($batch->status === 'eligible' && $expiry > $today) {
                $available += $batch->balance;
            }

            $balance = 0;
            $status = 'eligible';
            foreach ($events as $date => $eventList) {
                if ($date >= $startOn) {
                    break;
                }
                sort($eventList);
                foreach ($eventList as [, , , $delta, $newStatus]) {
                    $balance += $delta;
                    $status = $newStatus ?? $status;
                    $reconciled = $reconciled && $balance >= 0;
                }
            }

            foreach ($days as $date => &$values) {
                $eligible = $date < $expiry && $status === 'eligible';
                $values['opening'] += $eligible ? $balance : 0;
                $values['available'] = $values['available'] || ($eligible && $balance > 0);
                $history = $events[$date] ?? [];
                sort($history);
                foreach ($history as [, , , $delta, $newStatus, $usage]) {
                    $balance += $delta;
                    $status = $newStatus ?? $status;
                    $reconciled = $reconciled && $balance >= 0;
                    $values['available'] = $values['available'] || ($date < $expiry && $status === 'eligible' && $balance > 0);
                    $values['issue'] += $usage;
                }
                $values['closing'] += $date < $expiry && $status === 'eligible' ? $balance : 0;
                $values['physical'] += $balance;
            }
            unset($values);
        }

        if (! $reconciled) {
            foreach ($days as &$values) {
                $values['valid'] = false;
            }
            unset($values);
        }

        $complete = $reconciled && ! in_array(false, array_column($days, 'valid'), true);
        $quality = match (true) {
            ! $reconciled => 'Saldo atau kelayakan batch perlu direkonsiliasi dengan ledger.',
            $medicine->coverage_from === null => 'Saldo awal dan cakupan histori belum dikonfirmasi.',
            $coverage > $startOn => 'Histori item belum mencakup seluruh periode.',
            $gaps->isNotEmpty() => 'Histori memiliki tanggal yang ditandai belum lengkap.',
            default => null,
        };

        return [
            'days' => $days, 'available' => $reconciled && $medicine->coverage_from !== null ? $available : null,
            'complete' => $complete, 'quality' => $quality, 'last_issue' => $lastIssue, 'batches' => $batches,
        ];
    }
}
