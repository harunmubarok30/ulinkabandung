<?php

namespace App\Http\Requests;

use App\Models\PostComment;
use Illuminate\Foundation\Http\FormRequest;

class StorePostCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => trim($this->input('body'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:'.PostComment::MAX_BODY]];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required' => 'Tulis komentar Anda lebih dulu.',
            'body.max' => 'Komentar maksimal :max karakter.',
        ];
    }
}
