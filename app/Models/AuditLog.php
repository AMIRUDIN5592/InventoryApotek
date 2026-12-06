<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model log audit yang menyimpan jejak setiap aktivitas penting pengguna/sistem beserta payload perubahannya.
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** Pengguna yang melakukan aktivitas (null jika dipicu oleh proses terjadwal/sistem). */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
