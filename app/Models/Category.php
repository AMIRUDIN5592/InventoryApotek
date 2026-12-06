<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Model master kategori obat (misalnya Analgesik, Flu & batuk, Vitamin & suplemen).
 */
class Category extends Model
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
