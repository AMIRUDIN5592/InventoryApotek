<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model batch obat yang menyimpan nomor batch, tanggal kedaluwarsa, saldo fisik dalam satuan dasar, dan status kelayakan.
 */
class Batch extends Model
{
    protected $guarded = [];

    protected $attributes = ['balance' => 0, 'status' => 'eligible'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_on' => 'date',
            'received_at' => 'datetime',
        ];
    }

    /** Obat pemilik batch ini. */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}
