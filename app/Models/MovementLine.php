<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model baris buku besar (ledger) mutasi yang bersifat immutable: mencatat saldo sebelum, delta, dan saldo sesudah per batch.
 */
class MovementLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** Batch yang mengalami perubahan saldo. */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** Dokumen mutasi induk. */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(Movement::class);
    }

    /** Obat terkait pada baris mutasi ini. */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /** Satuan input yang digunakan saat transaksi dicatat. */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** Baris Purchase Order yang direalisasikan oleh penerimaan ini (opsional). */
    public function purchaseLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseLine::class);
    }
}
