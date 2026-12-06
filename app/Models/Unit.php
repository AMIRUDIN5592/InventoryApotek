<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Model master satuan obat (satuan dasar maupun satuan kemasan untuk konversi, mis. Tablet, Strip, Box, Botol).
 */
class Unit extends Model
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
