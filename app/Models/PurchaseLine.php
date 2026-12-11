<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model baris item obat pada Purchase Order beserta jumlah dipesan, jumlah diterima, dan waktu pemenuhan (untuk lead time).
 */
class PurchaseLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recommended_at_draft' => 'integer',
            'first_received_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** Dokumen Purchase Order induk. */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** Obat yang dipesan pada baris ini. */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /** Hasil analisis sumber rekomendasi kuantitas pesanan (opsional). */
    public function analysisResult(): BelongsTo
    {
        return $this->belongsTo(AnalysisResult::class);
    }
}
