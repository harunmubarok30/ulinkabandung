<?php

namespace App\Data;

/** Ringkasan hasil impor OSM (FC-11 langkah 8). */
final readonly class ImportSummary
{
    public function __construct(
        public int $named,           // elemen bernama yang lolos penyaringan awal
        public int $insideCity,      // di dalam batas salah satu kecamatan
        public int $added,           // tempat baru
        public int $alreadyExisting, // sudah ada (osm_type, osm_id) sehingga tidak ditimpa
        public int $skippedDuplicate, // nama sama dengan tempat lain dalam radius ganda, atau pernah digabung (osm_aliases)
        public int $skippedExcluded, // sengaja dihapus Admin / places:trim (osm_exclusions)
        public int $skippedOutside,  // di luar seluruh batas kecamatan (Kota Bandung dan sekitarnya)
        public int $skippedNoName,   // tanpa nama atau tanpa koordinat
        public int $facilityRows,
        public int $hourRows,
    ) {}

    /** @return array<string, int> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
