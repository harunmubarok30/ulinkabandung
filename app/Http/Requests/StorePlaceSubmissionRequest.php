<?php

namespace App\Http\Requests;

use App\Data\PlaceSubmissionData;
use App\Enums\SuitabilityTag;
use App\Enums\WifiSpeed;
use App\Rules\MaxWords;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** FC-9C · nama 3–150, kategori terdaftar, koordinat valid, bukti wajib bila mengaku pemilik. */
class StorePlaceSubmissionRequest extends FormRequest
{
    private const TIME = '/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $body = $this->input('review_body');
        $body = is_string($body) ? trim($body) : $body;
        $this->merge([
            'review_body' => $body === '' ? null : $body,
            'review_rating' => $this->filled('review_rating') ? $this->input('review_rating') : null,
            'review_wifi_speed' => $this->filled('review_wifi_speed') ? $this->input('review_wifi_speed') : null,
            'review_price_from' => StoreReviewRequest::normalizePrice($this->input('review_price_from')),
            'is_owner' => $this->boolean('is_owner'),
            'address' => $this->filled('address') ? trim((string) $this->input('address')) : null,
            'opening_hours' => array_values(array_filter((array) $this->input('opening_hours', []), fn ($h) => filled($h['opens_at'] ?? null) || filled($h['closes_at'] ?? null))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'between:3,150'],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string', 'max:255'],
            'opening_hours' => ['array', 'max:30'],
            'opening_hours.*.weekday' => ['required', 'integer', 'between:1,7'],
            'opening_hours.*.opens_at' => ['required', 'regex:'.self::TIME],
            'opening_hours.*.closes_at' => ['required', 'regex:'.self::TIME, 'different:opening_hours.*.opens_at'],
            'facility_codes' => ['array'],
            'facility_codes.*' => ['string', Rule::exists('facilities', 'code')],
            'is_owner' => ['boolean'],
            'evidence' => ['required_if:is_owner,true', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'submission_key' => ['required', 'uuid'],
            // Review pengusul (opsional): tayang bersama tempat setelah usulan disetujui. Pemilik tidak mereview tempatnya sendiri.
            'review_rating' => ['nullable', 'integer', 'between:1,5', 'prohibited_if:is_owner,true'],
            'review_body' => ['nullable', 'string', 'min:4', 'max:3000', new MaxWords(200), 'prohibited_unless:review_rating,1,2,3,4,5'],
            'review_suitability' => ['sometimes', 'array', 'max:4', 'prohibited_unless:review_rating,1,2,3,4,5'],
            'review_suitability.*' => ['string', 'distinct', Rule::in(array_column(SuitabilityTag::cases(), 'value'))],
            'review_wifi_speed' => ['nullable', Rule::enum(WifiSpeed::class), 'prohibited_unless:review_rating,1,2,3,4,5'],
            'review_price_from' => ['nullable', 'integer', 'between:1000,10000000', 'prohibited_unless:review_rating,1,2,3,4,5'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.between' => 'Nama tempat 3–150 karakter.',
            'evidence.required_if' => 'Lampirkan bukti kepemilikan bila Anda mengaku sebagai pemilik.',
            'evidence.mimes' => 'Bukti harus berformat PDF, JPG, atau PNG.',
            'evidence.max' => 'Ukuran bukti maksimal 5 MB.',
            'review_rating.between' => 'Rating harus antara 1 dan 5.',
            'review_rating.prohibited_if' => 'Pemilik tempat tidak dapat mereview tempatnya sendiri. Kosongkan rating atau lepas centang pemilik.',
            'review_body.min' => 'Teks review minimal 4 karakter, atau kosongkan saja.',
            'review_body.max' => 'Teks review terlalu panjang (paling banyak 200 kata).',
            'review_suitability.prohibited_unless' => 'Pilih rating bintang lebih dulu bila ingin memilih "Cocok untuk".',
            'review_body.prohibited_unless' => 'Pilih rating bintang lebih dulu bila ingin menulis review.',
            'review_suitability.max' => 'Pilih paling banyak 4 chip "Cocok untuk".',
            'review_wifi_speed.prohibited_unless' => 'Pilih rating bintang lebih dulu bila ingin menilai Wi-Fi.',
            'review_wifi_speed' => 'Pilih koneksi Wi-Fi: Ngebut, Cukup, atau Lemot.',
            'review_price_from.prohibited_unless' => 'Pilih rating bintang lebih dulu bila ingin mengisi harga.',
            'review_price_from.integer' => 'Harga mulai dari harus berupa angka rupiah, mis. 25000.',
            'review_price_from.between' => 'Harga mulai dari harus antara Rp1.000 dan Rp10.000.000.',
            'opening_hours.*.closes_at.different' => 'Jam tutup tidak boleh sama dengan jam buka.',
            'opening_hours.*.weekday.between' => 'Hari harus 1 (Senin) sampai 7 (Minggu).',
        ];
    }

    public function toData(): PlaceSubmissionData
    {
        $v = $this->validated();

        return new PlaceSubmissionData(
            name: trim($v['name']),
            categoryId: (int) $v['category_id'],
            lat: (float) $v['lat'],
            lng: (float) $v['lng'],
            address: $v['address'] ?? null,
            openingHours: array_map(fn ($h) => ['weekday' => (int) $h['weekday'], 'opens_at' => $h['opens_at'], 'closes_at' => $h['closes_at']], $v['opening_hours'] ?? []),
            facilityCodes: array_values($v['facility_codes'] ?? []),
            isOwner: (bool) $v['is_owner'],
            evidence: $this->file('evidence'),
            submissionKey: $v['submission_key'],
            reviewRating: isset($v['review_rating']) ? (int) $v['review_rating'] : null,
            reviewBody: $v['review_body'] ?? null,
            reviewSuitability: array_values($v['review_suitability'] ?? []),
            reviewWifiSpeed: isset($v['review_wifi_speed']) ? WifiSpeed::from($v['review_wifi_speed']) : null,
            reviewPriceFrom: isset($v['review_price_from']) ? (int) $v['review_price_from'] : null,
        );
    }
}
