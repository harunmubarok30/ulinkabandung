<?php

namespace App\Data;

/** Kriteria pencarian tervalidasi (FC-2); dibawa antar-lapisan dan tidak berubah. */
final readonly class SearchCriteria
{
    public function __construct(
        public ?string $q = null,
        public ?string $category = null,
        public ?int $district = null,
        public ?string $suitability = null,
        public bool $openNow = false,
        public string $view = 'list',
        public ?float $lat = null,
        public ?float $lng = null,
        /** @var list<string> kebutuhan penting: wifi, parkir (lihat NEEDS) */
        public array $needs = [],
    ) {}

    /** Kebutuhan yang bisa disaring beserta labelnya. Hanya yang datanya tersedia (fasilitas AVAILABLE atau Wi-Fi dari review). */
    public const NEEDS = ['wifi' => 'Ada Wi-Fi', 'colokan' => 'Ada stopkontak', 'parkir' => 'Ada parkir'];

    /** Tanpa kata kunci maupun filter apa pun: tampilkan beranda, bukan hasil pencarian. */
    public function isEmpty(): bool
    {
        return ($this->q === null || $this->q === '')
            && $this->category === null
            && $this->district === null
            && $this->suitability === null
            && ! $this->openNow
            && $this->needs === [];
    }

    /** @return array<string, mixed> parameter query yang bermakna (tanpa nilai kosong) */
    public function toQuery(): array
    {
        return array_filter([
            'q' => $this->q,
            'category' => $this->category,
            'district' => $this->district,
            'suitability' => $this->suitability,
            'open_now' => $this->openNow ? 1 : null,
            'view' => $this->view === 'map' ? 'map' : null,
            'needs' => $this->needs ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
