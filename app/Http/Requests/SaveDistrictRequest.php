<?php

namespace App\Http\Requests;

use App\Models\District;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin · tambah/ubah kecamatan. Batas wilayah wajib saat tambah; saat ubah boleh dikosongkan (dipertahankan). */
class SaveDistrictRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $district = $this->route('district');
        $editing = $district instanceof District;

        return [
            'bps_code' => ['required', 'string', 'max:10', Rule::unique('districts', 'bps_code')->ignore($editing ? $district->id : null)],
            'name' => ['required', 'string', 'max:64'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'boundary' => [$editing ? 'nullable' : 'required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $json = json_decode((string) $value, true);
                $type = is_array($json) ? ($json['type'] ?? null) : null;
                if (! in_array($type, ['Polygon', 'MultiPolygon'], true) || ! isset($json['coordinates'])) {
                    $fail('Batas wilayah harus berupa GeoJSON geometri Polygon atau MultiPolygon.');
                }
            }],
        ];
    }

    /** GeoJSON batas wilayah, atau null bila tidak diganti. */
    public function boundaryGeoJson(): ?string
    {
        $boundary = trim((string) $this->input('boundary'));

        return $boundary === '' ? null : $boundary;
    }
}
