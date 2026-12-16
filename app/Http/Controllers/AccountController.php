<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\UpdatePasswordRequest;
use App\Services\AccountService;
use App\Services\ContributionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** FC-13 · halaman Akun, kata sandi, dan penghapusan akun. */
class AccountController extends Controller
{
    public function show(Request $request, ContributionService $contribution): View
    {
        return view('account.show', ['user' => $request->user(), 'contribution' => $contribution->summary($request->user())]);
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        $hadPassword = $user->hasPassword();

        $user->password = $request->validated('password');
        $user->save();

        return back()->with('status', $hadPassword ? 'Kata sandi diganti.' : 'Kata sandi dipasang. Sekarang Anda bisa masuk dengan email dan kata sandi.');
    }

    public function destroy(DeleteAccountRequest $request, AccountService $accounts): RedirectResponse
    {
        $this->authorize('deleteAccount', $request->user());

        $accounts->anonymize($request->user(), $request->boolean('delete_reviews'));

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Akun telah dihapus.');
    }
}
