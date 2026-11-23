<?php

namespace App\Enums;

/** Koneksi Wi-Fi menurut pengunjung (diisi saat menulis review; opsional). */
enum WifiSpeed: string
{
    case FAST = 'FAST';
    case GOOD = 'GOOD';
    case SLOW = 'SLOW';

    public function label(): string
    {
        return match ($this) {
            self::FAST => 'Ngebut',
            self::GOOD => 'Cukup',
            self::SLOW => 'Lemot',
        };
    }

    /** Penjelasan singkat di formulir review, supaya pengunjung menilai dengan ukuran yang sama. */
    public function hint(): string
    {
        return match ($this) {
            self::FAST => 'Lancar buat WFC, meeting online & streaming',
            self::GOOD => 'Aman buat browsing & kerja ringan',
            self::SLOW => 'Sering putus-putus atau susah konek',
        };
    }

    /** Jumlah garis sinyal pada ikon Wi-Fi (3 = penuh). */
    public function bars(): int
    {
        return match ($this) {
            self::FAST => 3,
            self::GOOD => 2,
            self::SLOW => 1,
        };
    }

    /** Kelas warna Tailwind untuk lencana: hijau = ngebut, kuning = cukup, merah = lemot. */
    public function tone(): string
    {
        return match ($this) {
            self::FAST => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
            self::GOOD => 'bg-amber-50 text-amber-800 ring-amber-200',
            self::SLOW => 'bg-rose-50 text-rose-800 ring-rose-200',
        };
    }

    /** @return array<string, string> nilai => label, urutan tampil di formulir */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $speed) {
            $options[$speed->value] = $speed->label();
        }

        return $options;
    }
}
