<?php

namespace App\Enums;

/**
 * USER = pengguna terdaftar; OWNER = Pemilik Tempat (didapat otomatis saat Admin menyetujui klaim kepemilikan,
 * hanya mengelola tempat yang klaimnya disetujui); ADMIN = pengelola aplikasi, satu-satunya yang memutus
 * usulan tempat, laporan info, dan klaim.
 */
enum UserRole: string
{
    case USER = 'USER';
    case OWNER = 'OWNER';
    case ADMIN = 'ADMIN';

    public function label(): string
    {
        return match ($this) {
            self::USER => 'Pengguna',
            self::OWNER => 'Pemilik Tempat',
            self::ADMIN => 'Admin',
        };
    }
}
