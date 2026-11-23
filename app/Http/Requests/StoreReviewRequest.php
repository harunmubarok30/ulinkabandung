<?php

namespace App\Http\Requests;

use App\Data\ReviewData;
use App\Enums\SuitabilityTag;
use App\Enums\WifiSpeed;
use App\Rules\MaxWords;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FC-4B · rating wajib; teks kosong atau 4 karakter sampai 200 kata; chip dari daftar resmi dan tidak ganda;
 * foto ≤ 5. Validasi server adalah sumber kebenaran; CHECK di PostgreSQL menjadi lapis terakhir.
 */
class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $body = $this->input('body');
        $this->merge([
            'body' => is_string($body) && trim($body) === '' ? null : (is_string($body) ? trim($body) : $body),
            'wifi_speed' => $this->filled('wifi_speed') ? $this->input('wifi_speed') : null,
            'price_from' => self::normalizePrice($this->input('price_from')),
            'has_socket' => $this->input('has_socket') === null || $this->input('has_socket') === '' ? null : $this->input('has_socket'),
        ]);
    }

    /** "Rp 25.000" atau "25000" → 25000; kosong → null. Angka tidak sah dibiarkan agar ditolak validasi. */
    public static function normalizePrice(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $digits = preg_replace('/[^\d]/', '', $value);

            return $digits === '' ? $value : (int) $digits;
        }

        return $value;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['nullable', 'string', 'min:4', 'max:3000', new MaxWords(200)],
            'suitability' => ['sometimes', 'array', 'max:4'],
            'suitability.*' => ['string', 'distinct', Rule::in(array_column(SuitabilityTag::cases(), 'value'))],
            'wifi_speed' => ['nullable', Rule::enum(WifiSpeed::class)],
            'has_socket' => ['nullable', 'boolean'],
            'price_from' => ['nullable', 'integer', 'between:1000,10000000'],
            'photo_tokens' => ['sometimes', 'array', 'max:5'],
            'photo_tokens.*' => ['string', 'distinct', 'regex:/^[A-Za-z0-9]{40}$/'],
            'keep_photos' => ['sometimes', 'array', 'max:5'],
            'keep_photos.*' => ['integer', 'distinct'],
            'submission_key' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'rating.required' => 'Pilih rating 1–5 bintang.',
            'rating.between' => 'Rating harus antara 1 dan 5.',
            'body.min' => 'Teks review minimal 4 karakter, atau kosongkan saja.',
            'body.max' => 'Teks review terlalu panjang (paling banyak 200 kata).',
            'suitability.max' => 'Pilih paling banyak 4 chip "Cocok untuk".',
            'wifi_speed' => 'Pilih koneksi Wi-Fi: Ngebut, Cukup, atau Lemot.',
            'price_from.integer' => 'Harga mulai dari harus berupa angka rupiah, mis. 25000.',
            'price_from.between' => 'Harga mulai dari harus antara Rp1.000 dan Rp10.000.000.',
            'photo_tokens.max' => 'Maksimal 5 foto.',
        ];
    }

    public function toData(): ReviewData
    {
        $v = $this->validated();

        return new ReviewData(
            rating: (int) $v['rating'],
            body: $v['body'] ?? null,
            suitability: array_values($v['suitability'] ?? []),
            photoTokens: array_values($v['photo_tokens'] ?? []),
            keepPhotoIds: array_map('intval', array_values($v['keep_photos'] ?? [])),
            submissionKey: $v['submission_key'],
            wifiSpeed: isset($v['wifi_speed']) ? WifiSpeed::from($v['wifi_speed']) : null,
            priceFrom: isset($v['price_from']) ? (int) $v['price_from'] : null,
            hasSocket: isset($v['has_socket']) ? filter_var($v['has_socket'], FILTER_VALIDATE_BOOLEAN) : null,
        );
    }
}
