<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Throwable;

/**
 * FC-6 · Login dengan Google SSO. Tidak ada kata sandi; hanya nama, email, dan avatar yang disimpan.
 * Parameter state (CSRF) dan PKCE (code_challenge) dipasang pada pengalihan ke Google.
 */
class GoogleAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        // Simpan URL tujuan (langkah 1). Hanya jalur lokal yang diterima agar bukan open redirect.
        $next = (string) $request->query('next', '');
        if ($next !== '' && str_starts_with($next, '/') && ! str_starts_with($next, '//')) {
            $request->session()->put('url.intended', url($next));
        }

        /** @var AbstractProvider $driver */
        $driver = Socialite::driver('google')->scopes(['openid', 'profile', 'email'])->enablePKCE();

        // Login ulang sebelum hapus akun (FC-13): minta pemilih akun, jangan memakai sesi Google diam-diam.
        if ($request->boolean('ulang')) {
            $driver->with(['prompt' => 'select_account']);
        }

        return $driver->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $fallback = route('home');

        // Pengguna menolak atau membatalkan persetujuan (langkah 3).
        if ($request->filled('error')) {
            return redirect()->intended($fallback)->with('status', 'Login Google dibatalkan.');
        }

        try {
            /** @var AbstractProvider $provider */
            $provider = Socialite::driver('google');
            $google = $provider->enablePKCE()->user();
        } catch (Throwable $e) {
            report($e);

            return redirect($fallback)->with('error', 'Login Google gagal. Silakan coba lagi.');
        }

        // Langkah 5: alamat email harus terverifikasi oleh Google.
        $raw = $google->user ?? [];
        $verified = $raw['email_verified'] ?? $raw['verified_email'] ?? false;
        if (empty($google->getId()) || ! filter_var($verified, FILTER_VALIDATE_BOOLEAN)) {
            return redirect($fallback)->with('error', 'Login ditolak: email Google belum terverifikasi.');
        }

        // Langkah 6: cari berdasarkan google_sub. Akun lama yang sudah dihapus punya google_sub NULL (dan email NULL),
        // sehingga login berikutnya membuat akun baru tanpa data lama. Bila email Google (sudah terverifikasi) sama dengan
        // akun email+password yang aktif, akun itu ditautkan ke Google, bukan dibuat ganda (email unik).
        $linked = false;
        $user = DB::transaction(function () use ($google, &$linked): ?User {
            $email = mb_strtolower((string) $google->getEmail());
            $user = User::where('google_sub', $google->getId())->lockForUpdate()->first();

            if ($user === null && $email !== '') {
                $existing = User::whereNull('anonymized_at')->whereRaw('lower(email) = ?', [$email])->lockForUpdate()->first();
                if ($existing !== null && $existing->google_sub !== null) {
                    return null; // email ini sudah tertaut ke akun Google lain
                }
                if ($existing !== null) {
                    // Pendaftaran email+password belum memverifikasi kepemilikan email, sedangkan Google sudah. Sandi lama
                    // dinonaktifkan agar orang yang mendaftar dengan email orang lain tidak tetap bisa masuk setelah penautan.
                    $existing->forceFill([
                        'google_sub' => $google->getId(),
                        'avatar_url' => $existing->avatar_url ?? $google->getAvatar(),
                        'password' => null,
                        'email_verified_at' => $existing->email_verified_at ?? now(),
                        'last_login_at' => now(),
                    ])->save();
                    $linked = true;

                    return $existing;
                }
            }

            $user ??= new User;
            $user->fill([
                'google_sub' => $google->getId(),
                'email' => $email,
                'name' => mb_substr((string) ($google->getName() ?: $email), 0, 100),
                'avatar_url' => $google->getAvatar(),
                'last_login_at' => now(),
            ])->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();

            return $user;
        });

        if ($user === null) {
            return redirect()->route('login')->with('error', 'Email ini sudah tertaut ke akun Google yang berbeda. Masuk dengan akun Google yang sama seperti sebelumnya.');
        }

        // Langkah 7: sesi baru; ID sesi diregenerasi untuk mencegah session fixation.
        Auth::login($user);
        $request->session()->regenerate();

        $redirect = redirect()->intended($fallback);

        return $linked
            ? $redirect->with('status', 'Akun email Anda kini tertaut ke Google. Kata sandi lama dinonaktifkan demi keamanan; atur kata sandi baru di halaman Akun bila perlu.')
            : $redirect;
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Anda sudah keluar.');
    }
}
