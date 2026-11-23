<?php

namespace App\Policies;

use App\Enums\SubmissionStatus;
use App\Models\PlaceSubmission;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PlaceSubmissionPolicy
{
    /** FC-9A: usulan PENDING milik pengguna kurang dari 5 (batas antrean per akun). */
    public function create(User $user): Response
    {
        $pending = PlaceSubmission::where('submitted_by', $user->id)->where('status', SubmissionStatus::PENDING->value)->count();

        return $pending >= config('ulinkabandung.max_pending_submissions')
            ? Response::deny('Tunggu usulan sebelumnya ditinjau. Batas usulan yang menunggu adalah '.config('ulinkabandung.max_pending_submissions').' per akun.')
            : Response::allow();
    }

    /** FC-10B: hanya Admin, usulan masih PENDING, dan bukan usulan sendiri (kecuali tidak ada Admin lain). */
    public function decide(User $user, PlaceSubmission $submission): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny('Hanya Admin yang dapat meninjau usulan tempat baru.');
        }
        if ($submission->status !== SubmissionStatus::PENDING) {
            return Response::deny('Usulan ini sudah diputus.');
        }

        return $submission->submitted_by === $user->id && ! $user->isSoleReviewer()
            ? Response::deny('Anda tidak dapat meninjau usulan Anda sendiri.')
            : Response::allow();
    }
}
