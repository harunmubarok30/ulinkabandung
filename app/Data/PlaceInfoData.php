<?php

namespace App\Data;

/** Isian editor informasi tempat (FC-8) yang sudah tervalidasi; dipakai pemilik, moderator, dan admin. */
final readonly class PlaceInfoData
{
    /**
     * @param  list<array{name: string, price: int, is_signature: bool}>  $menu
     * @param  list<array{weekday: int, opens_at: string, closes_at: string}>  $openingHours
     * @param  array<string, string>  $facilities  kode fasilitas → AVAILABLE|UNAVAILABLE|UNKNOWN
     */
    public function __construct(
        public string $name,
        public int $categoryId,
        public float $lat,
        public float $lng,
        public ?string $address,
        public ?int $minPrice,
        public ?int $maxPrice,
        public array $menu,
        public array $openingHours,
        public array $facilities,
    ) {}
}
