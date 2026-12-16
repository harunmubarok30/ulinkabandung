<?php

namespace App\Http\Requests;

use App\Enums\ReportReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Laporan Pemilik Tempat atas postingan komunitas: alasan dan penjelasan wajib agar Admin bisa menilai take down. */
class OwnerReportPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['note' => is_string($this->input('note')) ? trim($this->input('note')) : $this->input('note')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::in(array_column(ReportReason::cases(), 'value'))],
            'note' => ['required', 'string', 'min:10', 'max:300'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Pilih alasan laporan.',
            'note.required' => 'Jelaskan kepada Admin apa yang tidak sesuai dari postingan ini.',
            'note.min' => 'Penjelasan minimal 10 karakter.',
            'note.max' => 'Penjelasan paling banyak 300 karakter.',
        ];
    }
}
