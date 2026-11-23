<?php

namespace App\Policies;

use App\Enums\OwnershipStatus;
use App\Enums\PlaceReportStatus;
use App\Enums\PlaceStatus;
use App\Models\Place;
use App\Models\PlaceOwnership;
use App\Models\PlaceReport;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PlacePolicy
{
    /** FC-8: pemilik berstatus VERIFIED. Klaim PENDING atau REJECTED tidak memberi hak mengubah data. */
    public function manage(User $user, Place $place): bool
    {
        return $place->isManagedBy($user);
    }

    /** Foto resmi tempat (sampul + galeri): pemilik terverifikasi tempat itu, atau Admin. */
    public function managePhotos(User $user, Place $place): bool
    {
        return $user->isAdmin() || $place->isManagedBy($user);
    }

    /** FC-8: belum punya klaim PENDING atau VERIFIED untuk tempat itu; klaim REJECTED boleh diajukan ulang (V.3). */
    public function claim(User $user, Place $place): Response
    {
        if ($place->status === PlaceStatus::DRAFT) {
            return Response::denyAsNotFound();
        }

        $existing = $place->ownerships()->where('user_id', $user->id)
            ->whereIn('status', [OwnershipStatus::PENDING->value, OwnershipStatus::VERIFIED->value])->first();

        return match ($existing?->status) {
            OwnershipStatus::PENDING => Response::deny('Klaim Anda sedang ditinjau Admin.'),
            OwnershipStatus::VERIFIED => Response::deny('Anda sudah menjadi pemilik terverifikasi tempat ini.'),
            default => Response::allow(),
        };
    }

    /** FC-10A: sudah login, bukan pemilik terverifikasi, dan belum punya laporan OPEN untuk tempat itu. */
    public function report(User $user, Place $place): Response
    {
        if ($place->isManagedBy($user)) {
            return Response::deny('Anda pemilik terverifikasi; ubah informasinya langsung lewat editor tempat.');
        }
        if ($place->reports()->where('reporter_id', $user->id)->where('status', PlaceReportStatus::OPEN->value)->exists()) {
            return Response::deny('Laporan Anda untuk tempat ini masih ditinjau Admin.');
        }

        return Response::allow();
    }

    /** FC-10C: hanya Admin, laporan masih OPEN, dan bukan laporannya sendiri (V.3). */
    public function decideReport(User $user, PlaceReport $report): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny('Hanya Admin yang dapat memutus laporan info tempat.');
        }
        if ($report->status !== PlaceReportStatus::OPEN) {
            return Response::deny('Laporan ini sudah diputus.');
        }

        return $report->reporter_id === $user->id && ! $user->isSoleReviewer()
            ? Response::deny('Anda tidak dapat memutus laporan Anda sendiri.')
            : Response::allow();
    }

    /** FC-10C: hanya Admin, klaim masih PENDING, dan bukan klaim sendiri. */
    public function verifyClaim(User $user, PlaceOwnership $ownership): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny('Hanya Admin yang dapat memverifikasi klaim.');
        }
        if ($ownership->status !== OwnershipStatus::PENDING) {
            return Response::deny('Klaim ini sudah diputus.');
        }

        return $ownership->user_id === $user->id && ! $user->isSoleReviewer()
            ? Response::deny('Anda tidak dapat memverifikasi klaim Anda sendiri.')
            : Response::allow();
    }
}
