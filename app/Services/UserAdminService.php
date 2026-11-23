<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** FC-12B (perluasan) · Admin membuat akun email + kata sandi, lengkap dengan audit. */
class UserAdminService
{
    public function __construct(private AuditLogger $audit) {}

    public function create(string $name, string $email, string $password, UserRole $role, User $admin): User
    {
        return DB::transaction(function () use ($name, $email, $password, $role, $admin): User {
            User::findUnverifiedPasswordAccount($email)?->delete();

            $user = new User;
            $user->fill(['name' => $name, 'email' => mb_strtolower($email)]);
            $user->password = $password;
            $user->role = $role;
            $user->email_verified_at = now(); // Admin yang menjamin email ini
            $user->save();

            $this->audit->log('user.created', $user, ['role' => $role->value], $admin);

            return $user;
        });
    }
}
