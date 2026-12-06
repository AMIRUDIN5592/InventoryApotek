<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model dokumen Purchase Order (pesanan pembelian obat ke distributor) beserta status siklus hidup dan perkiraan tiba (ETA).
 */
class PurchaseOrder extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'eta' => 'date',
            'sent_at' => 'datetime',
        ];
    }

    /** Distributor tujuan pemesanan. */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Pengguna pembuat draft Purchase Order. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Daftar baris obat yang dipesan dalam PO ini. */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class);
    }
}
