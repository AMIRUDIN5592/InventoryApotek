<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model versi parameter metode analisis (periode evaluasi, ambang FSN, lead time manual, review days, dan ambang DTE).
 */
class Parameter extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fast_threshold' => 'decimal:2',
            'manual_lead' => 'decimal:3',
            'review_days' => 'decimal:3',
            'effective_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /** Pengguna yang menyetujui berlakunya versi parameter ini. */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Mengambil versi parameter terakhir yang telah disetujui dan sudah melewati waktu efektif.
     */
    public static function current(): self
    {
        return self::query()->whereNotNull('approved_at')->where('effective_at', '<=', now())->latest('effective_at')->latest('id')->firstOrFail();
    }
}
