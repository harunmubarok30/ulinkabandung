<?php

namespace App\Enums;

enum SuitabilityTag: string
{
    case KELUARGA = 'KELUARGA';
    case NUGAS = 'NUGAS';
    case ROMBONGAN = 'ROMBONGAN';
    case PASANGAN = 'PASANGAN';

    public function label(): string
    {
        return match ($this) {
            self::KELUARGA => 'Keluarga',
            self::NUGAS => 'Nugas',
            self::ROMBONGAN => 'Rombongan',
            self::PASANGAN => 'Pasangan',
        };
    }

    /**
     * Kode kategori yang otomatis dianggap cocok untuk tag ini, sehingga filter tidak kosong
     * sebelum ada cukup suara pengunjung. Diatur di config ulinkabandung.suitability_categories.
     *
     * @return list<string>
     */
    public function categoryCodes(): array
    {
        return config('ulinkabandung.suitability_categories.'.$this->value, []);
    }

    /** @return array<string, string> nilai tag => label, urutan tampil di formulir */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $tag) {
            $options[$tag->value] = $tag->label();
        }

        return $options;
    }
}
