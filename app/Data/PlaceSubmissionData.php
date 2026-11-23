<?php

namespace App\Data;

use App\Enums\WifiSpeed;
use Illuminate\Http\UploadedFile;

/** Isian usulan tempat baru yang sudah tervalidasi (FC-9C). */
final readonly class PlaceSubmissionData
{
    /**
     * @param  list<array{weekday: int, opens_at: string, closes_at: string}>  $openingHours
     * @param  list<string>  $facilityCodes  kode fasilitas yang dinyatakan tersedia
     * @param  list<string>  $reviewSuitability  nilai SuitabilityTag untuk review pengusul
     */
    public function __construct(
        public string $name,
        public int $categoryId,
        public float $lat,
        public float $lng,
        public ?string $address,
        public array $openingHours,
        public array $facilityCodes,
        public bool $isOwner,
        public ?UploadedFile $evidence,
        public string $submissionKey,
        public ?int $reviewRating = null,
        public ?string $reviewBody = null,
        public array $reviewSuitability = [],
        public ?WifiSpeed $reviewWifiSpeed = null,
        public ?int $reviewPriceFrom = null,
    ) {}
}
