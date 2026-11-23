<?php

namespace App\Http\Requests;

use App\Enums\FacilityGroup;
use App\Models\Facility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin · tambah/ubah fasilitas. `code` hanya diisi saat tambah dan tidak berubah sesudahnya. */
class SaveFacilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:64'],
            'group' => ['required', Rule::in(array_column(FacilityGroup::cases(), 'value'))],
        ];

        if (! $this->route('facility') instanceof Facility) {
            $rules['code'] = ['required', 'string', 'max:32', 'regex:/^[a-z0-9_]+$/', Rule::unique('facilities', 'code')];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.regex' => 'Kode hanya boleh huruf kecil, angka, dan garis bawah.'];
    }
}
