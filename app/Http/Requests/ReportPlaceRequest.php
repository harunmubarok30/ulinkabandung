<?php

namespace App\Http\Requests;

use App\Enums\PlaceReportKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** FC-10A · catatan wajib untuk "info salah" dan "lainnya" (maks. 500 karakter). */
class ReportPlaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_column(PlaceReportKind::cases(), 'value'))],
            'note' => ['required_if:kind,WRONG_INFO,OTHER', 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['note.required_if' => 'Jelaskan informasi yang salah atau alasan Anda pada kolom catatan.'];
    }
}
