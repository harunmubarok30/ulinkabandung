<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk setiap respons.
 *
 * - Anti-clickjacking: halaman tidak boleh dibingkai situs lain (X-Frame-Options + CSP frame-ancestors).
 * - CSP ringan: membatasi <base>, tujuan formulir, dan plugin. Tidak membatasi script karena Alpine (eval) dan
 *   peta Leaflet membutuhkannya; CSP script yang longgar tidak menambah perlindungan.
 * - Lokasi hanya untuk situs ini (Tempat terdekat, pin usulan); kamera/mikrofon/pembayaran dimatikan.
 * - HSTS hanya dikirim lewat HTTPS, agar pengembangan di http://localhost tetap berjalan.
 * - Versi PHP tidak diumumkan (X-Powered-By).
 */
class SecurityHeaders
{
    private const CONTENT_SECURITY_POLICY = "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'";

    private const PERMISSIONS_POLICY = 'geolocation=(self), camera=(), microphone=(), payment=(), usb=()';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }
        $response->headers->remove('X-Powered-By');

        $headers = [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => self::PERMISSIONS_POLICY,
            'Content-Security-Policy' => self::CONTENT_SECURITY_POLICY,
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
