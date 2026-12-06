<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model header satu kali eksekusi snapshot analisis persediaan (`running`, `completed`, `superseded`, `failed`).
 */
class AnalysisRun extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_on' => 'date',
            'end_on' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    /** Versi parameter metode yang dipakai saat snapshot ini dihitung. */
    public function parameter(): BelongsTo
    {
        return $this->belongsTo(Parameter::class);
    }

    /** Seluruh baris hasil analisis per obat dalam snapshot ini. */
    public function results(): HasMany
    {
        return $this->hasMany(AnalysisResult::class);
    }
}
