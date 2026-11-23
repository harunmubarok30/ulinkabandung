<?php

namespace App\Http\Requests;

use App\Data\SearchCriteria;
use App\Enums\SuitabilityTag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** FC-2 · semua isian opsional dan dapat digabungkan. */
class SearchPlacesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Formulir HTML mengirim string kosong untuk isian yang tidak diisi.
        $this->merge(array_map(fn ($v) => $v === '' ? null : $v, $this->only(['q', 'category', 'district', 'suitability', 'open_now', 'view', 'lat', 'lng'])));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', Rule::exists('categories', 'code')],
            'district' => ['nullable', 'integer', Rule::exists('districts', 'id')],
            'suitability' => ['nullable', Rule::in(array_column(SuitabilityTag::cases(), 'value'))],
            'open_now' => ['nullable', 'boolean'],
            'view' => ['nullable', Rule::in(['list', 'map'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'needs' => ['nullable', 'array', 'max:'.count(SearchCriteria::NEEDS)],
            'needs.*' => ['string', Rule::in(array_keys(SearchCriteria::NEEDS))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'q.max' => 'Kata kunci paling banyak 100 karakter.',
            'category.exists' => 'Kategori tidak dikenal.',
            'district.exists' => 'Kecamatan tidak dikenal.',
            'needs.*.in' => 'Pilihan kebutuhan tidak dikenal.',
        ];
    }

    public function criteria(): SearchCriteria
    {
        $v = $this->validated();
        $q = isset($v['q']) ? trim($v['q']) : null;

        return new SearchCriteria(
            q: $q === '' ? null : $q,
            category: $v['category'] ?? null,
            district: isset($v['district']) ? (int) $v['district'] : null,
            suitability: $v['suitability'] ?? null,
            openNow: (bool) ($v['open_now'] ?? false),
            view: $v['view'] ?? 'list',
            lat: isset($v['lat']) ? (float) $v['lat'] : null,
            lng: isset($v['lng']) ? (float) $v['lng'] : null,
            needs: array_values(array_unique($v['needs'] ?? [])),
        );
    }
}
