<?php

namespace App\Enums;

/** Keputusan Admin atas laporan Kabar Wargi: sembunyikan isi yang dilaporkan, atau abaikan laporannya. */
enum PostReportDecision: string
{
    case HIDDEN = 'HIDDEN';
    case DISMISSED = 'DISMISSED';

    public function label(): string
    {
        return match ($this) {
            self::HIDDEN => 'Disembunyikan',
            self::DISMISSED => 'Diabaikan',
        };
    }
}
