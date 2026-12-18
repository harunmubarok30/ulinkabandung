<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReviewStatus;
use App\Enums\SubmissionStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeRoleRequest;
use App\Http\Requests\StoreUserRequest;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuditLogger;
use App\Services\TwoFactorService;
use App\Services\UserAdminService;
use App\Services\UserRoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

/** FC-12B · atur peran pengguna oleh Admin; perluasan: buat akun email + kata sandi dan hapus (anonimkan) akun. */
class AdminUserController extends Controller
{
    public function index(Request $request): View
    {
        $term = trim($request->string('q')->toString());
        $role = UserRole::tryFrom($request->string('role')->toString());

        $published = ReviewStatus::PUBLISHED->value;
        $approved = SubmissionStatus::APPROVED->value;

        $users = User::query()
            ->whereNull('anonymized_at')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$term}%")->orWhere('email', 'ilike', "%{$term}%")))
            ->when($role, fn ($q) => $q->where('role', $role->value))
            ->selectRaw('users.*, (SELECT count(*) FROM reviews r WHERE r.user_id = users.id AND r.status = ?) AS published_reviews, (SELECT count(*) FROM place_submissions s WHERE s.submitted_by = users.id AND s.status = ?) AS approved_submissions', [$published, $approved])
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $active = User::query()->whereNull('anonymized_at');
        $stats = [
            'total' => (clone $active)->count(),
            'new30' => (clone $active)->where('created_at', '>=', now()->subDays(30))->count(),
            'admins' => (clone $active)->where('role', UserRole::ADMIN->value)->count(),
            'owners' => (clone $active)->where('role', UserRole::OWNER->value)->count(),
            'contributors' => (int) DB::table('users')->whereNull('anonymized_at')->where(fn ($q) => $q
                ->whereExists(fn ($r) => $r->from('reviews')->whereColumn('reviews.user_id', 'users.id')->where('status', $published))
                ->orWhereExists(fn ($r) => $r->from('place_submissions')->whereColumn('place_submissions.submitted_by', 'users.id')->where('status', $approved)))->count(),
        ];

        return view('admin.users.index', ['users' => $users, 'term' => $term, 'roleFilter' => $role, 'roles' => UserRole::cases(), 'stats' => $stats]);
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

    public function resetTwoFactor(Request $request, User $user, TwoFactorService $twoFactor): RedirectResponse
    {
        $this->authorize('resetTwoFactor', $user);

        $twoFactor->disable($user, $request->user());

        return back()->with('status', "MFA {$user->name} dimatikan. Ia perlu memasangnya lagi setelah masuk.");
    }

    /**
     * Tautan atur ulang kata sandi untuk diberikan Admin langsung (mis. lewat WhatsApp) setelah memastikan identitas
     * pemiliknya. Sama dengan tautan email: berlaku 60 menit, sekali pakai, token disimpan sebagai hash. Tautan
     * hanya tampil sekali dan tidak dicatat; audit log menyimpan siapa membuatnya untuk siapa.
     */
    public function createPasswordResetLink(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('createPasswordResetLink', $user);

        $token = Password::broker()->createToken($user);
        $audit->log('user.password_reset_link_created', $user, [], $request->user());

        return back()
            ->with('status', "Tautan atur ulang untuk {$user->name} dibuat.")
            ->with('password_reset_link', [
                'name' => $user->name,
                'url' => route('password.reset', ['token' => $token, 'email' => $user->email]),
            ]);
    }

    public function destroy(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $this->authorize('anonymize', $user);

        $name = $user->name;
        $accounts->anonymize($user, false, $request->user());

        return redirect()->route('admin.users.index')->with('status', "Akun {$name} dihapus (dianonimkan); review-nya tetap tampil sebagai \"Pengguna terhapus\".");
    }
}
