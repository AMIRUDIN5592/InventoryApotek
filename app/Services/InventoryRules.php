<?php

namespace App\Services;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

final class InventoryRules
{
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

    public static function fsn(int $period, int $available, int $frequency, int $minimum, string|int $threshold, ?string $quality): array
    {
        $reason = $quality ?? match (true) {
            $frequency < 0 || $frequency > $available || $available > $period => 'Jumlah hari tersedia atau hari pengeluaran tidak valid.',
            $available < $minimum => 'Hari tersedia di bawah batas minimum.',
            default => null,
        };
        $rate = $reason === null && $available > 0 ? 100 * $frequency / $available : null;
        $category = match (true) {
            $rate === null => 'unclassified',
            BigRational::ofFraction(100 * $frequency, $available)->isGreaterThanOrEqualTo($threshold) => 'fast',
            $frequency > 0 => 'slow',
            $available === $period => 'nonmoving',
            default => 'unclassified',
        };

        return [
            'h' => $available, 'f' => $frequency, 't' => $period, 'fr' => $rate, 'category' => $category,
            'reason' => $reason ?? ($category === 'unclassified' ? 'Tidak ada pengeluaran dan stok tidak tersedia sepanjang periode.' : null),
        ];
    }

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

    public static function batchPriority(string $severity, string $fsn): string
    {
        return match (true) {
            in_array($severity, ['expired', 'expiry', 'critical'], true) => 'Kritis',
            $severity === 'high' => $fsn === 'nonmoving' ? 'Kritis' : 'Tinggi',
            $severity === 'early' => match ($fsn) {
                'nonmoving' => 'Tinggi',
                'slow' => 'Waspada',
                default => 'Dini',
            },
            $fsn === 'unclassified' => 'Verifikasi',
            $fsn === 'nonmoving' => 'Waspada',
            default => 'Rutin',
        };
    }

    public static function recommendation(string $status, string $fsn, ?int $q, int $outstanding): array
    {
        [$priority, $reason] = match (true) {
            $fsn === 'unclassified' => [3, 'Verifikasi kelengkapan data FSN.'],
            $fsn === 'nonmoving' && $status === 'stockout' => [3, 'Tinjau kembali kebutuhan layanan.'],
            $fsn === 'nonmoving' && $status === 'overstock' => [2, 'Prioritaskan evaluasi penumpukan dan retur.'],
            $fsn === 'nonmoving' => [3, 'Evaluasi kebutuhan, saldo, kondisi batch, dan kemungkinan retur.'],
            $status === 'review' => [3, 'Verifikasi parameter dan histori Min-Max.'],
            $fsn === 'fast' && in_array($status, ['stockout', 'critical'], true) => [1, 'Evaluasi pengadaan mendesak dan periksa PO aktif.'],
            $fsn === 'fast' && $status === 'low' => [2, 'Prioritaskan tinjauan Q dan periksa posisi persediaan.'],
            in_array($status, ['stockout', 'critical'], true) => [2, 'Evaluasi kebutuhan layanan dan pesanan aktif.'],
            $status === 'low' => [3, 'Evaluasi kebutuhan sebelum pengadaan.'],
            $status === 'overstock' && $fsn === 'slow' => [2, 'Evaluasi pengurangan persediaan.'],
            $status === 'overstock' => [3, 'Evaluasi pengadaan berikutnya.'],
            $fsn === 'fast' => [4, 'Pantau stok secara rutin.'],
            default => [4, 'Pantau pemakaian.'],
        };
        if ($outstanding > 0 && $q === 0 && in_array($status, ['stockout', 'critical', 'low'], true)) {
            $reason .= ' Pantau penerimaan PO aktif.';
        }

        return compact('priority', 'reason');
    }
}
