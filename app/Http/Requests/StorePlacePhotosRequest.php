<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Foto resmi tempat: satu atau beberapa berkas; jenis asli dicek ulang dari magic bytes di PhotoService. */
class StorePlacePhotosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'photos' => ['required', 'array', 'min:1', 'max:'.(int) config('ulinkabandung.max_place_photos')],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'photos.required' => 'Pilih minimal satu foto.',
            'photos.max' => 'Unggah paling banyak :max foto sekaligus.',
            'photos.*.mimes' => 'Format foto harus JPG, PNG, atau WEBP.',
            'photos.*.max' => 'Ukuran tiap foto maksimal 5 MB.',
            'photos.*.uploaded' => 'Foto gagal diunggah. Periksa koneksi lalu coba lagi.',
        ];
    }
}
