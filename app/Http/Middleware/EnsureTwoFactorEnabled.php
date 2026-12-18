<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin dan Pemilik Tempat yang masuk dengan kata sandi wajib memasang MFA. Sebelum terpasang, setiap halaman ber-login
 * mengarah ke Keamanan akun (halaman itu sendiri tetap bisa dibuka).
 */
class EnsureTwoFactorEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->mustUseTwoFactor() && ! $user->hasTwoFactorEnabled() && ! $request->routeIs('account.security*')) {
            return redirect()->route('account.security')
                ->with('error', 'Peran '.$user->role->label().' wajib memasang verifikasi dua langkah sebelum melanjutkan.');
        }

        return $next($request);
    }
}
