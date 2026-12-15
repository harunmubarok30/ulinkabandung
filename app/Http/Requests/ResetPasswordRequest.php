<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Atur ulang kata sandi dari tautan email: aturan kata sandi sama dengan saat mendaftar. */
class ResetPasswordRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', RegisterRequest::passwordNotEmail($this->string('email')->toString()), Password::defaults(), 'max:128'],
        ];
    }
}
