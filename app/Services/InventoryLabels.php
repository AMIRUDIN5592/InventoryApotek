<?php

namespace App\Services;

final class InventoryLabels
{
    public const STOCK = ['stockout' => 'Stok kosong', 'critical' => 'Stok kritis', 'low' => 'Stok rendah', 'normal' => 'Normal', 'overstock' => 'Stok berlebih', 'review' => 'Perlu tinjauan'];

    public const FSN = ['fast' => 'Fast', 'slow' => 'Slow', 'nonmoving' => 'Non-Moving', 'unclassified' => 'Unclassified'];

    public const BATCH = ['eligible' => 'Layak', 'quarantine' => 'Karantina', 'damaged' => 'Rusak', 'blocked' => 'Diblokir'];

    public const ROLES = ['admin' => 'Admin', 'clerk' => 'Petugas', 'pharmacist' => 'Apoteker'];

    public const TYPES = ['receipt' => 'Obat masuk', 'opening' => 'Saldo awal', 'issue' => 'Obat keluar', 'return' => 'Retur pemasok', 'damage' => 'Rusak', 'disposal' => 'Pemusnahan', 'adjustment' => 'Penyesuaian opname', 'reversal' => 'Pembalikan'];

    public const ORDER = ['draft' => 'Draft', 'approved' => 'Disetujui', 'sent' => 'Dikirim', 'partial' => 'Parsial', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];

    public const PRIORITY = [1 => 'Mendesak', 2 => 'Prioritas tinggi', 3 => 'Perlu evaluasi', 4 => 'Monitoring'];

    public const DTE = ['expired' => 'Kedaluwarsa', 'expiry' => 'Kedaluwarsa hari ini', 'critical' => 'Kritis', 'high' => 'Tinggi', 'early' => 'Dini', 'normal' => 'Normal'];

    public static function label(?string $value): string
    {
        $labels = self::STOCK + self::FSN + self::BATCH + self::ROLES + self::TYPES + self::ORDER + self::DTE + [
            'posted' => 'Diposting', 'pending' => 'Menunggu persetujuan', 'rejected' => 'Ditolak',
            'superseded' => 'Digantikan', 'running' => 'Diproses', 'failed' => 'Gagal',
            'reviewed' => 'Ditinjau', 'deferred' => 'Ditunda', 'other' => 'Tindakan lain',
        ];

        return $labels[$value] ?? ($value ?? '—');
    }

    public static function number(int|float|string|null $value, int $decimals = 0): string
    {
        return $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
    }
}
