<?php

namespace App\Http\Requests;

use App\Enums\ReportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** FC-7A · alasan wajib; catatan wajib bila alasannya "lainnya". */
class ReportReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::in(array_column(ReportReason::cases(), 'value'))],
            'note' => ['required_if:reason,OTHER', 'nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['note.required_if' => 'Jelaskan alasan Anda pada kolom catatan.'];
    }
}
