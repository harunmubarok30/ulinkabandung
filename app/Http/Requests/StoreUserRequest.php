<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** FC-12B (perluasan) · Admin membuat akun email + kata sandi untuk peran apa pun. */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim($this->string('email')->toString()))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', RegisterRequest::emailNotTaken(replaceUnverified: true)],
            'password' => ['required', 'string', 'confirmed', RegisterRequest::passwordNotEmail($this->string('email')->toString()), Password::defaults(), 'max:128'],
            'role' => ['required', Rule::in(array_column(UserRole::cases(), 'value'))],
        ];
    }
}
