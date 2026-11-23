<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Atur atau ganti kata sandi sendiri. Akun hanya-Google boleh menambah kata sandi tanpa kata sandi lama. */
class UpdatePasswordRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $hasPassword = $this->user()->hasPassword();

        return [
            'current_password' => $hasPassword ? ['required', 'current_password'] : ['prohibited'],
            'password' => array_merge(
                ['required', 'string', 'confirmed'],
                $hasPassword ? ['different:current_password'] : [],
                [Password::defaults(), 'max:128'],
            ),
        ];
    }
}
