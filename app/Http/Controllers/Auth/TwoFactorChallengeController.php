<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Langkah kedua login email + kata sandi bagi akun ber-MFA. Kata sandi yang benar hanya menyimpan "menunggu kode" di sesi
 * (5 menit); pengguna baru benar-benar masuk setelah kode authenticator atau kode cadangan benar.
 */
class TwoFactorChallengeController extends Controller
{
    public const SESSION_KEY = 'two_factor.pending';

    private const PENDING_MINUTES = 5;

    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 900;

    /** Dipanggil PasswordAuthController setelah kata sandi benar. */
    public static function begin(Request $request, User $user): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, ['id' => $user->getKey(), 'expires' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp()]);

        return redirect()->route('two-factor.challenge');
    }

    public function show(Request $request): View|RedirectResponse
    {
        if ($this->pendingUser($request) === null) {
            return $this->restart($request);
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return $this->restart($request);
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);

        // Batas per akun (bukan per IP), agar tebakan kode tidak bisa dibagi ke banyak alamat.
        $limiterKey = 'two-factor:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ATTEMPTS)) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('login')->withErrors(['email' => 'Terlalu banyak kode salah. Coba masuk lagi '.ceil(RateLimiter::availableIn($limiterKey) / 60).' menit lagi.']);
        }

        $isAppCode = preg_match('/^\d{6}$/', (string) preg_replace('/\s+/', '', $data['code'])) === 1;
        $valid = $isAppCode ? $twoFactor->verifyCode($user, $data['code']) : $twoFactor->useRecoveryCode($user, $data['code']);

        if (! $valid) {
            RateLimiter::hit($limiterKey, self::LOCK_SECONDS);

            return back()->withErrors(['code' => 'Kode salah atau sudah pernah dipakai.']);
        }

        RateLimiter::clear($limiterKey);
        $request->session()->forget(self::SESSION_KEY);

        $user->forceFill(['last_login_at' => now()])->save();
        Auth::login($user);
        $request->session()->regenerate();

        $redirect = redirect()->intended(route('home'));
        if (! $isAppCode) {
            $left = $twoFactor->remainingRecoveryCodes($user);
            $redirect->with('status', "Anda masuk dengan kode cadangan. Sisa {$left} kode; buat kode baru di Keamanan akun bila hampir habis.");
        }

        return $redirect;
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::whereNull('anonymized_at')->find($pending['id'] ?? null);

        return $user !== null && $user->hasTwoFactorEnabled() ? $user : null;
    }

    private function restart(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('login')->with('error', 'Sesi verifikasi berakhir. Masukkan email dan kata sandi lagi.');
    }
}
