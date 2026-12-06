<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Controller autentikasi pengguna (tampilan login, verifikasi kredensial dengan rate limiter, dan logout).
 */
class AuthController extends Controller
{
    /**
     * Menampilkan halaman formulir masuk (`/masuk`).
     */
    public function show(): View
    {
        return view('auth.login');
    }

    /**
     * Memverifikasi identitas (username atau email) dan kata sandi pengguna aktif,
     * menerapkan batas percobaan login (rate limiting), meregenerasi sesi, dan mencatat log audit.
     */
    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['identity' => 'required|string|max:200', 'password' => 'required|string|max:1000']);
        $identity = Str::lower($data['identity']);
        $key = 'inventory-login:'.hash('sha256', $identity.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['identity' => 'Terlalu banyak percobaan. Coba kembali dalam '.RateLimiter::availableIn($key).' detik.']);
        }

        $field = str_contains($identity, '@') ? 'email' : 'username';
        if (! Auth::attempt([$field => $identity, 'password' => $data['password'], 'active' => true])) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['identity' => 'Identitas atau kata sandi tidak valid.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        Audit::record('login', 'users:'.$request->user()->id);

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Mencatat log logout, mengeluarkan sesi pengguna, dan mengembalikan ke halaman masuk.
     */
    public function logout(Request $request): RedirectResponse
    {
        Audit::record('logout', 'users:'.$request->user()->id);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
