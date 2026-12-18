<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Lupa kata sandi: tautan atur ulang lewat email (berlaku 60 menit, sekali pakai).
 * - Jawaban permintaan tautan selalu sama agar tidak membocorkan email mana yang terdaftar.
 * - Email dicocokkan tanpa memedulikan huruf besar/kecil; akun yang sudah dihapus tidak pernah dilayani.
 * - Tautan selalu memakai APP_URL (lihat AppServiceProvider), bukan Host dari pengunjung.
 * - Membuka tautan membuktikan email milik pengguna, jadi email ikut ditandai terverifikasi.
 */
class PasswordResetController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        // Server tanpa pengiriman email: halaman Lupa kata sandi menampilkan jalan lain, tidak ada yang dikirim.
        if (! config('ulinkabandung.email_delivery')) {
            return redirect()->route('password.request');
        }

        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $user = $this->findActiveUser($data['email']);
        if ($user !== null) {
            try {
                Password::broker()->sendResetLink(['email' => $user->email]);
            } catch (Throwable $e) {
                // Kegagalan SMTP tidak boleh menjadi error 500 atau membedakan jawaban.
                report($e);
            }
        }

        return back()->with('status', 'Jika email itu terdaftar, tautan untuk mengatur ulang kata sandi sudah dikirim dan berlaku 60 menit. Periksa kotak masuk dan folder spam.');
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function update(ResetPasswordRequest $request): RedirectResponse
    {
        $user = $this->findActiveUser($request->validated('email'));

        $status = $user === null ? PasswordBroker::INVALID_USER : Password::broker()->reset(
            [
                'email' => $user->email,
                'token' => $request->validated('token'),
                'password' => $request->validated('password'),
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (User $user, string $password): void {
                $user->password = $password;
                $user->setRememberToken(Str::random(60));
                if (! $user->hasVerifiedEmail()) {
                    $user->email_verified_at = now();
                }
                $user->save();

                event(new PasswordReset($user));
            },
        );

        if ($status === PasswordBroker::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.');
        }

        return back()->withInput($request->only('email'))
            ->withErrors(['email' => 'Tautan atur ulang tidak berlaku, sudah dipakai, atau sudah kedaluwarsa. Minta tautan baru.']);
    }

    private function findActiveUser(string $email): ?User
    {
        return User::whereNull('anonymized_at')
            ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->first();
    }
}
