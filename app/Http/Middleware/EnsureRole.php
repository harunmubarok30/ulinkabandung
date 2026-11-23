<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * role:OWNER meloloskan Pemilik Tempat dan ADMIN; role:ADMIN hanya ADMIN.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        $allowed = match (UserRole::tryFrom($role)) {
            UserRole::ADMIN => $user?->isAdmin(),
            UserRole::OWNER => $user?->isPlaceOwner() || $user?->isAdmin(),
            default => false,
        };

        abort_unless($allowed, 403);

        return $next($request);
    }
}
