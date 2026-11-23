<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** FC-8 · bukti kepemilikan (NIB atau izin usaha): PDF, JPG, PNG ≤ 5 MB. */
class ClaimPlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'evidence.required' => 'Lampirkan bukti kepemilikan.',
            'evidence.mimes' => 'Bukti harus berformat PDF, JPG, atau PNG.',
            'evidence.max' => 'Ukuran bukti maksimal 5 MB.',
        ];
    }
}
