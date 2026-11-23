<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** FC-5 · satu berkas per permintaan; jenis asli dicek ulang dari magic bytes di PhotoService. */
class UploadPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photo.mimes' => 'Format foto harus JPG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
            'photo.uploaded' => 'Foto gagal diunggah. Periksa koneksi lalu coba lagi.',
        ];
    }
}
