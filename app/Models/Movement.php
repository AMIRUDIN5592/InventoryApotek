<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Model dokumen header mutasi persediaan (draft, terposting, dibatalkan, atau pembalikan/reversal).
 */
class Movement extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    /** Distributor terkait (pada penerimaan atau retur pemasok). */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Pengguna pembuat dokumen mutasi. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Baris-baris ledger perubahan saldo batch yang dihasilkan saat dokumen diposting. */
    public function lines(): HasMany
    {
        return $this->hasMany(MovementLine::class);
    }

    /** Dokumen asal yang dibalikkan (hanya terisi pada dokumen bertipe `reversal`). */
    public function original(): BelongsTo
    {
        return $this->belongsTo(Movement::class, 'reverses_id');
    }

    /** Dokumen pembalikan yang membatalkan mutasi ini (jika pernah dibalikkan). */
    public function reversal(): HasOne
    {
        return $this->hasOne(Movement::class, 'reverses_id');
    }
}
