<?php

namespace App\Http\Requests;

use App\Data\PlaceInfoData;
use App\Enums\FacilityStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dipakai bersama OwnerPlaceController, PlaceQueueController@fixReport, dan AdminPlaceController@update.
 * Otorisasi dilakukan controller (PlacePolicy / middleware role), bukan di sini.
 */
class UpdatePlaceInfoRequest extends FormRequest
{
    private const TIME = '/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        // Baris kosong dari formulir dinamis (menu/jam buka yang belum diisi) dibuang.
        $this->merge([
            'menu' => array_values(array_filter((array) $this->input('menu', []), fn ($m) => filled($m['name'] ?? null))),
            'opening_hours' => array_values(array_filter((array) $this->input('opening_hours', []), fn ($h) => filled($h['opens_at'] ?? null) || filled($h['closes_at'] ?? null))),
            'min_price' => $this->input('min_price') === '' ? null : $this->input('min_price'),
            'max_price' => $this->input('max_price') === '' ? null : $this->input('max_price'),
            'address' => $this->filled('address') ? trim((string) $this->input('address')) : null,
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
            'min_price' => ['nullable', 'integer', 'min:0', 'required_with:max_price'],
            'max_price' => ['nullable', 'integer', 'min:0', 'gte:min_price', 'required_with:min_price'],
            'menu' => ['array', 'max:100'],
            'menu.*.name' => ['required', 'string', 'max:100', 'distinct'],
            'menu.*.price' => ['required', 'integer', 'min:0'],
            'menu.*.is_signature' => ['nullable', 'boolean'],
            'opening_hours' => ['array', 'max:30'],
            'opening_hours.*.weekday' => ['required', 'integer', 'between:1,7'],
            'opening_hours.*.opens_at' => ['required', 'regex:'.self::TIME],
            'opening_hours.*.closes_at' => ['required', 'regex:'.self::TIME, 'different:opening_hours.*.opens_at'],
            'facilities' => ['array'],
            'facilities.*' => ['string', Rule::in(array_column(FacilityStatus::cases(), 'value'))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.between' => 'Nama tempat 3–150 karakter.',
            'max_price.gte' => 'Harga maksimal tidak boleh lebih kecil dari harga minimal.',
            'min_price.required_with' => 'Isi harga minimal dan maksimal sekaligus, atau kosongkan keduanya.',
            'max_price.required_with' => 'Isi harga minimal dan maksimal sekaligus, atau kosongkan keduanya.',
            'menu.*.name.distinct' => 'Nama menu tidak boleh sama.',
            'opening_hours.*.closes_at.different' => 'Jam tutup tidak boleh sama dengan jam buka.',
            'opening_hours.*.weekday.between' => 'Hari harus 1 (Senin) sampai 7 (Minggu).',
        ];
    }

    public function toData(): PlaceInfoData
    {
        $v = $this->validated();

        return new PlaceInfoData(
            name: trim($v['name']),
            categoryId: (int) $v['category_id'],
            lat: (float) $v['lat'],
            lng: (float) $v['lng'],
            address: $v['address'] ?? null,
            minPrice: isset($v['min_price']) ? (int) $v['min_price'] : null,
            maxPrice: isset($v['max_price']) ? (int) $v['max_price'] : null,
            menu: array_map(fn ($m) => ['name' => trim($m['name']), 'price' => (int) $m['price'], 'is_signature' => (bool) ($m['is_signature'] ?? false)], $v['menu'] ?? []),
            openingHours: array_map(fn ($h) => ['weekday' => (int) $h['weekday'], 'opens_at' => $h['opens_at'], 'closes_at' => $h['closes_at']], $v['opening_hours'] ?? []),
            facilities: $v['facilities'] ?? [],
        );
    }
}
