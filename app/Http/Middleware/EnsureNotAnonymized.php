<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sesi yang masih hidup di perangkat lain berakhir begitu akunnya dihapus (FC-13 langkah 6, "hapus sesi").
 * Basis data tidak menyimpan sesi, jadi pengecekannya dilakukan di setiap permintaan.
 */
class EnsureNotAnonymized
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isAnonymized()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $next($request);
    }
}
