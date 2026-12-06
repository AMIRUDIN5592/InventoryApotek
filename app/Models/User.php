<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Model akun pengguna aplikasi persediaan dengan dukungan multi-peran (`roles`: admin, clerk, pharmacist)
 * serta status keaktifan akun (`active`).
 */
#[Fillable(['name', 'username', 'email', 'password', 'roles', 'active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['active' => true];

    /**
     * Definisi konversi tipe atribut model (password ter-hash otomatis, roles JSON -> array, active -> boolean).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'roles' => 'array',
            'active' => 'boolean',
        ];
    }
}
