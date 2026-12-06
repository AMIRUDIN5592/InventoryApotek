<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model peringatan dini persediaan untuk kondisi stok (`stock`), kedaluwarsa/kelayakan batch (`expiry`), dan kualitas data (`quality`).
 */
class InventoryAlert extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'acknowledged_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** Obat yang memicu peringatan ini. */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /** Batch spesifik yang terkait (terisi untuk peringatan jenis `expiry`). */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}
