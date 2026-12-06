<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model baris detail stock opname untuk satu batch (saldo sistem pada cutoff, saldo fisik, dan ID mutasi terakhir).
 */
class OpnameLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** Batch yang dihitung pada baris opname ini. */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}
