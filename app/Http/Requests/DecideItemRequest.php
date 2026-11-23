<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Keputusan Admin (FC-10B/10C). decision menyesuaikan jenis item:
 * usulan approve|reject, laporan close|dismiss, klaim valid|invalid. Catatan wajib saat menolak usulan.
 */
class DecideItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approve', 'reject', 'close', 'dismiss', 'valid', 'invalid'])],
            'note' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
            'duplicate_of' => ['nullable', 'integer', Rule::exists('places', 'id')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['note.required_if' => 'Tulis alasan penolakan agar pengusul tahu apa yang perlu diperbaiki.'];
    }
}
