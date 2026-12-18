<?php

use App\Exceptions\DomainRuleException;
use App\Http\Middleware\EnsureNotAnonymized;
use App\Http\Middleware\EnsureRecentLogin;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Header keamanan (anti-clickjacking, nosniff, HSTS di HTTPS, versi PHP disembunyikan) untuk semua respons.
        $middleware->append(SecurityHeaders::class);

        // Hanya menerima Host milik APP_URL (dan subdomainnya) agar tautan di email (verifikasi, atur ulang kata sandi)
        // tidak bisa diarahkan ke domain penyerang lewat header Host palsu. Otomatis tidak aktif di lokal dan saat tes.
        $middleware->trustHosts();

        $middleware->alias([
            'role' => EnsureRole::class,
            'recent.login' => EnsureRecentLogin::class,
            'two_factor' => EnsureTwoFactorEnabled::class,
        ]);

        // Sesi di perangkat lain berakhir setelah akunnya dihapus (FC-13).
        // Harus jalan sesudah sesi dimulai tetapi sebelum Authenticate, jadi didaftarkan ke daftar prioritas.
        $middleware->appendToGroup('web', EnsureNotAnonymized::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureNotAnonymized::class);

        // Tamu yang membuka halaman ber-login dialihkan ke halaman masuk (email/kata sandi atau Google); URL tujuan tersimpan untuk kembali (FC-6).
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Tautan verifikasi email yang rusak atau kedaluwarsa.
        $exceptions->render(function (InvalidSignatureException $e, Request $request) {
            return redirect()->route('login')->with('error', 'Tautan verifikasi tidak valid atau sudah kedaluwarsa. Kirim ulang email verifikasi di bawah.');
        });

        // Pelanggaran aturan bisnis adalah alur normal (pesan untuk pengguna), bukan galat: jangan penuhi log.
        $exceptions->dontReport(DomainRuleException::class);

        // Pelanggaran aturan bisnis: pesannya aman ditampilkan, jadi jangan berubah menjadi halaman 500.
        $exceptions->render(function (DomainRuleException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        });
    })->create();
