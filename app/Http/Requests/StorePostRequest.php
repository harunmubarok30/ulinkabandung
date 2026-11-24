<?php

namespace App\Http\Requests;

use App\Models\Post;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Kabar Wargi · cerita wajib (≤ 1.000 karakter), kategori master wajib kecuali menautkan tempat (kategori lalu
 * mengikuti tempat), foto 0–5 berupa token unggahan dari POST /foto.
 */
class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'body' => is_string($this->input('body')) ? trim($this->input('body')) : $this->input('body'),
            'place' => $this->filled('place') ? $this->input('place') : null,
            'photo_tokens' => array_values(array_filter((array) $this->input('photo_tokens', []), 'is_string')),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:3', 'max:'.Post::MAX_BODY],
            'category' => ['required_without:place', 'nullable', 'string', Rule::exists('categories', 'code')],
            'place' => ['nullable', 'string', 'max:255'],
            'photo_tokens' => ['array', 'max:'.Post::MAX_PHOTOS],
            'photo_tokens.*' => ['string', 'regex:/^[A-Za-z0-9]{40}$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required' => 'Tulis cerita atau kabar Anda lebih dulu.',
            'body.min' => 'Cerita terlalu singkat. Tulis minimal 3 karakter.',
            'body.max' => 'Cerita maksimal :max karakter.',
            'category.required_without' => 'Pilih kategori postingan, atau tautkan tempat.',
            'category.exists' => 'Kategori tidak dikenal.',
            'photo_tokens.max' => 'Maksimal :max foto per postingan.',
            'photo_tokens.*.regex' => 'Salah satu foto tidak valid. Unggah ulang fotonya.',
        ];
    }

    /** @return list<string> */
    public function photoTokens(): array
    {
        return $this->validated('photo_tokens', []);
    }
}
