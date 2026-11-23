<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Halaman "Terdekat": posisi pengguna datang dari izin lokasi peramban (lat dan lng harus berpasangan).
 * Tanpa keduanya halaman hanya meminta izin lokasi; koordinat tidak disimpan di server.
 */
class NearbyPlacesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(fn ($v) => $v === '' ? null : $v, $this->only(['lat', 'lng', 'category', 'radius', 'open_now'])));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'category' => ['nullable', 'string', Rule::exists('categories', 'code')],
            'radius' => ['nullable', 'integer', Rule::in(config('ulinkabandung.nearby_page_radii_m'))],
            'open_now' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'lat.required_with' => 'Lokasi tidak lengkap. Aktifkan lokasi lalu coba lagi.',
            'lng.required_with' => 'Lokasi tidak lengkap. Aktifkan lokasi lalu coba lagi.',
            'lat.between' => 'Lokasi tidak valid.',
            'lng.between' => 'Lokasi tidak valid.',
            'category.exists' => 'Kategori tidak dikenal.',
            'radius.in' => 'Jangkauan tidak tersedia.',
        ];
    }

    public function hasLocation(): bool
    {
        return $this->validated('lat') !== null && $this->validated('lng') !== null;
    }

    public function latitude(): float
    {
        return (float) $this->validated('lat');
    }

    public function longitude(): float
    {
        return (float) $this->validated('lng');
    }

    public function radiusMeters(): int
    {
        return (int) ($this->validated('radius') ?? config('ulinkabandung.nearby_page_default_radius_m'));
    }
}
