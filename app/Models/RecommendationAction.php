<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model catatan tindak lanjut rekomendasi hasil analisis (`reviewed`, `deferred`, `other`) oleh pengguna.
 */
class RecommendationAction extends Model
{
    protected $guarded = [];

    /** Pengguna yang mencatat tindak lanjut rekomendasi. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
