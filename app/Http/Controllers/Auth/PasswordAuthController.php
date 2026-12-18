<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Throwable;

/**
 * FC-6 (perluasan) · login dan daftar dengan email + kata sandi; Google tetap tersedia di halaman yang sama.
 * Akun kata sandi baru bisa masuk setelah emailnya diverifikasi lewat tautan bertanda tangan, sehingga orang
 * tidak dapat memakai email milik orang lain. Mode demo (REQUIRE_EMAIL_VERIFICATION=false) melewati syarat itu.
 */
class PasswordAuthController extends Controller
{
    public function showLogin(Request $request): View
    {
        $this->rememberNext($request);

        return view('auth.login', ['reauth' => $request->boolean('ulang')]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = User::whereNull('anonymized_at')
            ->whereRaw('lower(email) = ?', [mb_strtolower($data['email'])])
            ->first();

        if ($user === null || ! $user->hasPassword() || ! Hash::check($data['password'], $user->password)) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'Email atau kata sandi salah.']);
        }

        // Mode demo: akun yang belum terverifikasi boleh masuk dan ditandai terverifikasi, agar tidak bisa digantikan
        // pendaftar lain (aturan penggantian akun belum terverifikasi) setelah mulai dipakai.
        if (! $this->requiresEmailVerification() && ! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        // Dicek setelah kata sandi benar agar orang lain tidak bisa menebak email mana yang terdaftar.
        if (! $user->hasVerifiedEmail()) {
            return back()->withInput($request->only('email'))
                ->with('unverified_email', $user->email)
                ->withErrors(['email' => 'Email belum diverifikasi. Buka tautan di email yang kami kirim, atau kirim ulang di bawah.']);
        }

        // Akun ber-MFA: kata sandi benar baru separuh jalan; masuk setelah kode authenticator atau kode cadangan benar.
        if ($user->hasTwoFactorEnabled()) {
            return TwoFactorChallengeController::begin($request, $user);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function showRegister(Request $request): View
    {
        $this->rememberNext($request);

        return view('auth.register');
    }

    public function register(RegisterRequest $request): RedirectResponse
    {
        // Akun lama dengan email sama yang belum diverifikasi diganti: ia tidak pernah bisa masuk, jadi tidak punya data.
        $user = DB::transaction(function () use ($request): User {
            User::findUnverifiedPasswordAccount($request->validated('email'))?->delete();

            $user = new User;
            $user->fill(['name' => $request->validated('name'), 'email' => $request->validated('email')]);
            $user->password = $request->validated('password');
            $user->save();

            return $user;
        });

        if (! $this->requiresEmailVerification()) {
            // Mode demo: tanpa email, pendaftar langsung terverifikasi dan masuk.
            $user->markEmailAsVerified();
            Auth::login($user);
            $request->session()->regenerate();

            return redirect()->intended(route('home'))->with('status', 'Akun dibuat. Selamat datang, '.$user->name.'!');
        }

        if (! $this->sendVerification($user)) {
            return redirect()->route('login')->with('unverified_email', $user->email)
                ->with('error', 'Akun dibuat, tetapi email verifikasi belum terkirim. Tekan "Kirim ulang email verifikasi" di bawah.');
        }

        return redirect()->route('login')->with('status', 'Akun dibuat. Kami mengirim tautan verifikasi ke '.$user->email.'. Buka tautan itu, lalu masuk.');
    }

    /** Tautan bertanda tangan dari email: membuktikan email milik pendaftar. Tidak memerlukan login. */
    public function verifyEmail(int $id, string $hash): RedirectResponse
    {
        $user = User::whereNull('anonymized_at')->find($id);

        if ($user === null || ! hash_equals(sha1((string) $user->getEmailForVerification()), $hash)) {
            return redirect()->route('login')->with('error', 'Tautan verifikasi tidak berlaku lagi. Daftar ulang atau kirim ulang email verifikasi.');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return redirect()->route('login')->with('status', 'Email terverifikasi. Silakan masuk.');
    }

    /** Jawaban selalu sama agar tidak membocorkan email mana yang terdaftar; dibatasi per email dan per IP. */
    public function resendVerification(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $reply = back()->with('status', 'Jika email itu terdaftar dan belum diverifikasi, tautan baru sudah dikirim. Periksa kotak masuk dan folder spam.');

        $user = User::findUnverifiedPasswordAccount($data['email']);
        if ($user !== null && RateLimiter::attempt('verification-resend:'.sha1(mb_strtolower($data['email'])), 3, fn () => true, 3600)) {
            $this->sendVerification($user);
        }

        return $reply;
    }

    private function requiresEmailVerification(): bool
    {
        return (bool) config('ulinkabandung.require_email_verification');
    }

    /** Kegagalan SMTP tidak boleh membuat pendaftaran error 500; pengguna cukup diminta kirim ulang. */
    private function sendVerification(User $user): bool
    {
        try {
            $user->sendEmailVerificationNotification();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Hanya jalur lokal yang diterima agar bukan open redirect (sama seperti login Google). */
    private function rememberNext(Request $request): void
    {
        $next = (string) $request->query('next', '');
        if ($next !== '' && str_starts_with($next, '/') && ! str_starts_with($next, '//')) {
            $request->session()->put('url.intended', url($next));
        }
    }
}
