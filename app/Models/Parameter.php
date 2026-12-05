<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Parameter extends Model
{
    protected $guarded = [];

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

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public static function current(): self
    {
        return self::query()->whereNotNull('approved_at')->where('effective_at', '<=', now())->latest('effective_at')->latest('id')->firstOrFail();
    }
}
