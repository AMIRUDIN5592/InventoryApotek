<?php

namespace App\Services;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Kumpulan aturan perhitungan murni (pure domain rules) untuk metode Min-Max Stock,
 * evaluasi DTE (Days To Expiry) / FEFO, dan prioritas rekomendasi tindak lanjut.
 */
final class InventoryRules
{
    /**
     * Menghitung batas Safety Stock (SS), Minimum (MIN), Maximum (MAX), posisi persediaan (IP),
     * status stok, serta kuantitas usulan pemesanan (Q) menggunakan aritmetika rasional presisi tinggi.
     *
     * @param  array<int, int>  $daily  Daftar pemakaian layanan harian pada hari yang valid
     * @return array<string, mixed>
     */
    public static function minMax(array $daily, int|string|null $lead, int|string|null $review, ?int $available, int $outstanding, ?string $quality): array
    {
        $n = count($daily);
        $total = array_sum($daily);
        $mdu = $n > 0 ? max($daily) : null;
        $adu = $n > 0 ? BigRational::ofFraction($total, $n) : null;
        $position = $available === null ? null : $available + $outstanding;
        $reason = $quality ?? match (true) {
            $available === null => 'Saldo belum terverifikasi.',
            $total <= 0 => 'Pemakaian layanan dalam periode bernilai nol.',
            $lead === null || BigRational::of($lead)->isLessThanOrEqualTo(0) => 'Lead time positif belum tersedia.',
            default => null,
        };
        $limits = ['ss' => null, 'min' => null, 'max' => null];
        $raw = $limits;
        if ($reason === null) {
            $safety = BigRational::of($mdu)->minus($adu)->multipliedBy($lead);
            $minimum = BigRational::of($mdu)->multipliedBy($lead);
            $maximum = $minimum->plus($adu->multipliedBy($review ?? $lead));
            foreach (['ss' => $safety, 'min' => $minimum, 'max' => $maximum] as $key => $value) {
                $raw[$key] = $value->toFloat();
                $limits[$key] = $value->toScale(0, RoundingMode::Ceiling)->toInt();
            }
        }
        $status = match (true) {
            $available === 0 => 'stockout',
            $reason !== null => 'review',
            $available <= $limits['ss'] => 'critical',
            $available <= $limits['min'] => 'low',
            $available <= $limits['max'] => 'normal',
            default => 'overstock',
        };
        $q = $reason === null ? ($position <= $limits['min'] ? max(0, $limits['max'] - $position) : 0) : null;

        return $limits + [
            'raw' => $raw, 'adu' => $adu?->toFloat(), 'mdu' => $mdu, 'n' => $n,
            'usage' => $total, 'position' => $position, 'q' => $q, 'status' => $status, 'reason' => $reason,
            'dos' => $available !== null && $total > 0 ? $available * $n / $total : null,
            'ssp' => $limits['min'] > 0 ? max(0, $limits['min'] - $available) / $limits['min'] * 100 : null,
            'op' => $limits['max'] > 0 ? max(0, $available - $limits['max']) / $limits['max'] * 100 : null,
        ];
    }

    /**
     * Menentukan tingkat peringatan kedaluwarsa berdasarkan sisa hari (DTE) terhadap ambang parameter aktif.
     */
    public static function dte(int $days, int $critical = 30, int $high = 60, int $early = 90): string
    {
        return match (true) {
            $days < 0 => 'expired',
            $days === 0 => 'expiry',
            $days <= $critical => 'critical',
            $days <= $high => 'high',
            $days <= $early => 'early',
            default => 'normal',
        };
    }

    /**
     * Menentukan tingkat prioritas peninjauan batch berdasarkan tingkat keparahan DTE (FEFO).
     */
    public static function batchPriority(string $severity): string
    {
        return match (true) {
            in_array($severity, ['expired', 'expiry', 'critical'], true) => 'Kritis',
            $severity === 'high' => 'Tinggi',
            $severity === 'early' => 'Dini',
            default => 'Rutin',
        };
    }

    /**
     * Menyusun prioritas (1–4) dan narasi rekomendasi tindak lanjut berdasarkan status Min-Max, Q, dan OO.
     *
     * @return array{priority: int, reason: string}
     */
    public static function recommendation(string $status, ?int $q, int $outstanding): array
    {
        [$priority, $reason] = match ($status) {
            'stockout', 'critical' => [1, 'Evaluasi pengadaan mendesak dan periksa PO aktif.'],
            'low' => [2, 'Prioritaskan tinjauan Q dan periksa posisi persediaan.'],
            'overstock' => [3, 'Evaluasi pengurangan persediaan dan tunda pengadaan berikutnya.'],
            'review' => [3, 'Verifikasi parameter dan histori Min-Max.'],
            default => [4, 'Pantau stok secara rutin.'],
        };
        if ($outstanding > 0 && $q === 0 && in_array($status, ['stockout', 'critical', 'low'], true)) {
            $reason .= ' Pantau penerimaan PO aktif.';
        }

        return compact('priority', 'reason');
    }
}
