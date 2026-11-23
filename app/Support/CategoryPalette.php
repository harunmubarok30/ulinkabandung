<?php

namespace App\Support;

use App\Models\Category;

/**
 * Warna kategori yang sama di peta (titik dan tombol penyaring) dan di kartu tempat, supaya daftar dan peta terasa menyatu.
 * Warna ditentukan urutan id kategori; kategori melebihi jumlah warna memakai ulang dari awal.
 */
final class CategoryPalette
{
    public const COLORS = ['#d97706', '#2563eb', '#16a34a', '#dc2626', '#7c3aed', '#0891b2', '#db2777', '#65a30d'];

    public const FALLBACK = '#57534e';

    /**
     * @param  iterable<Category>  $categories  sudah terurut menurut id
     * @return array<int, string> id kategori → warna heksadesimal
     */
    public static function for(iterable $categories): array
    {
        $colors = [];
        $index = 0;
        foreach ($categories as $category) {
            $colors[(int) $category->id] = self::COLORS[$index % count(self::COLORS)];
            $index++;
        }

        return $colors;
    }
}
