<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model hasil perhitungan Min-Max, FSN, dan rekomendasi untuk satu obat pada satu snapshot analisis.
 */
class AnalysisResult extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * Konversi kolom JSON `metrics` dan `days` menjadi array PHP.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metrics' => 'array',
            'days' => 'array',
        ];
    }

    /** Obat yang dianalisis pada baris hasil ini. */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /** Snapshot eksekusi analisis (`AnalysisRun`) pemilik hasil ini. */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AnalysisRun::class, 'analysis_run_id');
    }

    /** Daftar catatan tindak lanjut rekomendasi oleh apoteker/admin. */
    public function actions(): HasMany
    {
        return $this->hasMany(RecommendationAction::class);
    }
}
