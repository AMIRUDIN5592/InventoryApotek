<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware pemeriksaan status akun aktif pada setiap request terautentikasi.
 * Jika akun dinonaktifkan saat sesi masih berjalan, sesi langsung diputus dan diarahkan ke halaman login.
 */
class ActiveAccount
{
    /**
     * Memastikan pengguna yang sedang login masih berstatus aktif sebelum melanjutkan request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        return $next($request);
    }
}
