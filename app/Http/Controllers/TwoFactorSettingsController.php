<?php

namespace App\Http\Controllers;

use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman Keamanan akun: memasang, membuat ulang kode cadangan, dan mematikan MFA. Rahasia yang sedang dipasang disimpan di
 * sesi (server) sampai kode pertama benar, sehingga MFA tidak pernah aktif dengan rahasia yang belum terbukti terpindai.
 */
class TwoFactorSettingsController extends Controller
{
    private const SETUP_KEY = 'two_factor.setup_secret';

    public function show(Request $request, TwoFactorService $twoFactor): View
    {
        $user = $request->user();
        $setup = null;

        if ($user->hasPassword() && ! $user->hasTwoFactorEnabled()) {
            $secret = $request->session()->get(self::SETUP_KEY);
            if (! is_string($secret)) {
                $secret = $twoFactor->newSecret();
                $request->session()->put(self::SETUP_KEY, $secret);
            }
            $setup = ['secret' => trim(chunk_split($secret, 4, ' ')), 'qr' => $twoFactor->qrDataUri($user, $secret)];
        }

        return view('account.security', [
            'user' => $user,
            'setup' => $setup,
            'remaining' => $user->hasTwoFactorEnabled() ? $twoFactor->remainingRecoveryCodes($user) : 0,
        ]);
    }

    public function store(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $request->user();
        $secret = $request->session()->get(self::SETUP_KEY);
        if (! $user->hasPassword() || $user->hasTwoFactorEnabled() || ! is_string($secret)) {
            return redirect()->route('account.security');
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:16']]);

        $codes = $twoFactor->enable($user, $secret, $data['code']);
        if ($codes === null) {
            return back()->withErrors(['code' => 'Kode tidak cocok. Pastikan jam ponsel tepat, lalu masukkan kode yang sedang tampil.']);
        }

        $request->session()->forget(self::SETUP_KEY);

        return redirect()->route('account.security')
            ->with('status', 'Verifikasi dua langkah aktif.')
            ->with('recovery_codes', $codes);
    }

    public function regenerate(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password']]);

        $user = $request->user();
        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('account.security');
        }

        return redirect()->route('account.security')
            ->with('status', 'Kode cadangan baru dibuat. Kode lama tidak berlaku lagi.')
            ->with('recovery_codes', $twoFactor->regenerateRecoveryCodes($user));
    }

    public function destroy(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password']]);

        $user = $request->user();
        if ($user->mustUseTwoFactor()) {
            return back()->withErrors(['current_password' => 'Verifikasi dua langkah wajib untuk peran '.$user->role->label().' dan tidak bisa dimatikan.']);
        }

        if ($user->hasTwoFactorEnabled()) {
            $twoFactor->disable($user, $user);
        }

        return redirect()->route('account.security')->with('status', 'Verifikasi dua langkah dimatikan.');
    }
}
