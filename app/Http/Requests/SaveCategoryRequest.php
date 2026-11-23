<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin · tambah/ubah kategori. `code` hanya diisi saat tambah dan tidak berubah sesudahnya. */
class SaveCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['name' => ['required', 'string', 'max:64']];

        if (! $this->route('category') instanceof Category) {
            $rules['code'] = ['required', 'string', 'max:32', 'regex:/^[a-z0-9_]+$/', Rule::unique('categories', 'code')];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.regex' => 'Kode hanya boleh huruf kecil, angka, dan garis bawah.'];
    }
}
