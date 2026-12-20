<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model master obat beserta relasi kategori, satuan dasar, konversi kemasan, distributor, dan daftar batch.
 */
class Medicine extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'coverage_from' => 'date',
            'purchase_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'initial_stock' => 'integer',
        ];
    }

    /** Kategori pengelompokan obat. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Satuan dasar penyimpanan saldo (misalnya Tablet, Botol, Tube). */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** Distributor utama yang dipakai sebagai sumber perhitungan lead time historis. */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** Seluruh distributor terkait yang memasok obat ini. */
    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class);
    }

    /** Satuan kemasan alternatif beserta faktor konversi ke satuan dasar (pivot `factor`). */
    public function conversions(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'medicine_units')->withPivot('factor');
    }

    /** Seluruh batch fisik obat ini. */
    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }
}
