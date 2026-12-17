<?php

namespace App\Data;

use App\Enums\WifiSpeed;

/** Isian review tervalidasi (FC-4B); rating satu-satunya yang wajib. */
final readonly class ReviewData
{
    /**
     * @param  list<string>  $suitability  nilai SuitabilityTag, tanpa duplikat
     * @param  list<string>  $photoTokens  token foto baru hasil FC-5
     * @param  list<int>  $keepPhotoIds  id foto lama yang dipertahankan (mode perbarui)
     * @param  ?WifiSpeed  $wifiSpeed  koneksi Wi-Fi menurut penulis; null = tidak diisi
     * @param  ?int  $priceFrom  harga mulai dari (Rp per orang); null = tidak diisi
     * @param  ?bool  $hasSocket  ada stopkontak menurut penulis; null = tidak dijawab
     */
    public function __construct(
        public int $rating,
        public ?string $body,
        public array $suitability,
        public array $photoTokens,
        public array $keepPhotoIds,
        public string $submissionKey,
        public ?WifiSpeed $wifiSpeed = null,
        public ?int $priceFrom = null,
        public ?bool $hasSocket = null,
    ) {}
}
