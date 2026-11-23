<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aksi sensitif (hapus akun, FC-13) hanya boleh bila login terakhir <= 15 menit, agar perangkat
 * yang tertinggal dalam keadaan login tidak dapat dipakai menghapus akun. Selain itu: login ulang (FC-6).
 */
class EnsureRecentLogin
{
    public const MAX_AGE_MINUTES = 15;

    public function handle(Request $request, Closure $next): Response
    {
        $last = $request->user()?->last_login_at;

        if ($last === null || $last->lt(now()->subMinutes(self::MAX_AGE_MINUTES))) {
            // Setelah login ulang kembalikan pengguna ke halaman Akun, bukan ke URL DELETE.
            $request->session()->put('url.intended', route('account.show'));

            return redirect()->route('login', ['ulang' => 1])
                ->with('status', 'Demi keamanan, masuk ulang sebelum menghapus akun.');
        }

        return $next($request);
    }
}
