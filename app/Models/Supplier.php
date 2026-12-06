<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Model master distributor / pemasok obat (PBF).
 */
class Supplier extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }
}
