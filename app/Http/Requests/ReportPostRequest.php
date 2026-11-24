<?php

namespace App\Http\Requests;

use App\Enums\ReportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Laporan Kabar Wargi: alasan wajib; catatan wajib bila "lainnya"; comment_id diisi bila yang dilaporkan komentar. */
class ReportPostRequest extends FormRequest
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
            'note' => ['required_if:reason,OTHER', 'nullable', 'string', 'max:300'],
            'comment_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Pilih alasan laporan.',
            'note.required_if' => 'Jelaskan alasan Anda pada kolom catatan.',
        ];
    }
}
