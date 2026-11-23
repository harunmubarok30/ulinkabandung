<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeRoleRequest;
use App\Http\Requests\StoreUserRequest;
use App\Models\User;
use App\Services\AccountService;
use App\Services\UserAdminService;
use App\Services\UserRoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** FC-12B · atur peran pengguna oleh Admin; perluasan: buat akun email + kata sandi dan hapus (anonimkan) akun. */
class AdminUserController extends Controller
{
    public function index(Request $request): View
    {
        $term = trim($request->string('q')->toString());

        $users = User::query()
            ->whereNull('anonymized_at')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$term}%")->orWhere('email', 'ilike', "%{$term}%")))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users, 'term' => $term, 'roles' => UserRole::cases()]);
    }

    public function create(): View
    {
        return view('admin.users.create', ['roles' => UserRole::cases()]);
    }

    public function store(StoreUserRequest $request, UserAdminService $users): RedirectResponse
    {
        $user = $users->create(
            $request->validated('name'),
            $request->validated('email'),
            $request->validated('password'),
            UserRole::from($request->validated('role')),
            $request->user(),
        );

        return redirect()->route('admin.users.index')->with('status', "Akun {$user->name} dibuat. Berikan kata sandinya secara aman.");
    }

    public function changeRole(ChangeRoleRequest $request, User $user, UserRoleService $roles): RedirectResponse
    {
        $this->authorize('changeRole', $user);

        $roles->changeRole($user, UserRole::from($request->string('role')->toString()), $request->user());

        return back()->with('status', "Peran {$user->name} diperbarui.");
    }

    public function destroy(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $this->authorize('anonymize', $user);

        $name = $user->name;
        $accounts->anonymize($user, false, $request->user());

        return redirect()->route('admin.users.index')->with('status', "Akun {$name} dihapus (dianonimkan); review-nya tetap tampil sebagai \"Pengguna terhapus\".");
    }
}
