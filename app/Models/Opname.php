<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model dokumen sesi stock opname yang merekam waktu cutoff, status persetujuan, dan dokumen mutasi penyesuaiannya.
 */
class Opname extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cutoff' => 'datetime',
        ];
    }

    /** Petugas yang mengajukan sesi stock opname. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Dokumen mutasi penyesuaian (`adjustment`) yang diterbitkan saat opname disetujui. */
    public function movement(): BelongsTo
    {
        return $this->belongsTo(Movement::class);
    }

    /** Daftar baris perbandingan saldo sistem vs hasil hitung fisik per batch. */
    public function lines(): HasMany
    {
        return $this->hasMany(OpnameLine::class);
    }
}
