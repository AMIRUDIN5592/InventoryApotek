<?php

namespace App\Services;

/**
 * Kamus label antarmuka berbahasa Indonesia dan pemformat angka standar lokal (koma/titik)
 * untuk status stok, FSN, kelayakan batch, peran, jenis mutasi, PO, prioritas, dan DTE.
 */
final class InventoryLabels
{
    /** @var array<string, string> Label status persediaan Min-Max */
    public const STOCK = ['stockout' => 'Stok kosong', 'critical' => 'Stok kritis', 'low' => 'Stok rendah', 'normal' => 'Normal', 'overstock' => 'Stok berlebih', 'review' => 'Perlu tinjauan'];

    /** @var array<string, string> Label kategori klasifikasi FSN */
    public const FSN = ['fast' => 'Fast', 'slow' => 'Slow', 'nonmoving' => 'Non-Moving', 'unclassified' => 'Unclassified'];

    /** @var array<string, string> Label status kelayakan batch */
    public const BATCH = ['eligible' => 'Layak', 'quarantine' => 'Karantina', 'damaged' => 'Rusak', 'blocked' => 'Diblokir'];

    /** @var array<string, string> Label peran pengguna aplikasi */
    public const ROLES = ['admin' => 'Admin', 'clerk' => 'Petugas', 'pharmacist' => 'Apoteker'];

    /** @var array<string, string> Label jenis dokumen mutasi persediaan */
    public const TYPES = ['receipt' => 'Obat masuk', 'opening' => 'Saldo awal', 'issue' => 'Obat keluar', 'return' => 'Retur pemasok', 'damage' => 'Rusak', 'disposal' => 'Pemusnahan', 'adjustment' => 'Penyesuaian opname', 'reversal' => 'Pembalikan'];

    /** @var array<string, string> Label status siklus hidup Purchase Order */
    public const ORDER = ['draft' => 'Draft', 'approved' => 'Disetujui', 'sent' => 'Dikirim', 'partial' => 'Parsial', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];

    /** @var array<int, string> Label tingkat prioritas rekomendasi tindak lanjut */
    public const PRIORITY = [1 => 'Mendesak', 2 => 'Prioritas tinggi', 3 => 'Perlu evaluasi', 4 => 'Monitoring'];

    /** @var array<string, string> Label kategori sisa hari kedaluwarsa (Days To Expiry) */
    public const DTE = ['expired' => 'Kedaluwarsa', 'expiry' => 'Kedaluwarsa hari ini', 'critical' => 'Kritis', 'high' => 'Tinggi', 'early' => 'Dini', 'normal' => 'Normal'];

    /**
     * Menerjemahkan kode status/enum internal menjadi label tampilan yang ramah dibaca.
     */
    public static function label(?string $value): string
    {
        $labels = self::STOCK + self::FSN + self::BATCH + self::ROLES + self::TYPES + self::ORDER + self::DTE + [
            'posted' => 'Diposting', 'pending' => 'Menunggu persetujuan', 'rejected' => 'Ditolak',
            'superseded' => 'Digantikan', 'running' => 'Diproses', 'failed' => 'Gagal',
            'reviewed' => 'Ditinjau', 'deferred' => 'Ditunda', 'other' => 'Tindakan lain',
        ];

        return $labels[$value] ?? ($value ?? '—');
    }

    /**
     * Memformat angka menggunakan pemisah ribuan titik dan desimal koma; mengembalikan '—' bila null.
     */
    public static function number(int|float|string|null $value, int $decimals = 0): string
    {
        return $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
    }

    /**
     * Memformat nominal mata uang Rupiah (tanpa desimal bila bilangan bulat).
     */
    public static function currency(int|float|string|null $value): string
    {
        if ($value === null) {
            return '—';
        }
        $amount = (float) $value;
        $decimals = abs($amount - round($amount)) > 0.001 ? 2 : 0;

        return 'Rp '.self::number($amount, $decimals);
    }
}
