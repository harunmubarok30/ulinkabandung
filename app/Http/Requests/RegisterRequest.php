<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/** Daftar akun email + kata sandi. Peran selalu USER; peran lain hanya diberikan Admin. */
class RegisterRequest extends FormRequest
{
    /**
     * Tanpa pengiriman email (EMAIL_DELIVERY=false) kepemilikan email tidak bisa dibuktikan, jadi daftar mandiri hanya
     * lewat Google. Kiriman formulir ditolak (403) sebelum divalidasi.
     */
    public function authorize(): bool
    {
        return (bool) config('ulinkabandung.email_delivery');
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
            'email' => ['required', 'email', 'max:255', self::emailNotTaken(replaceUnverified: true)],
            'password' => ['required', 'string', 'confirmed', self::passwordNotEmail($this->string('email')->toString()), Password::defaults(), 'max:128'],
        ];
    }

    /** Kata sandi tidak boleh sama dengan email; dibandingkan tanpa membedakan huruf besar/kecil (email sudah huruf kecil). */
    public static function passwordNotEmail(string $email): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($email): void {
            if (mb_strtolower((string) $value) === mb_strtolower($email)) {
                $fail('Kata sandi tidak boleh sama dengan email.');
            }
        };
    }

    /** Email unik tanpa membedakan huruf besar/kecil di antara akun aktif (juga akun Google). */
    public static function emailNotTaken(?User $ignore = null, bool $replaceUnverified = false): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($ignore, $replaceUnverified): void {
            $taken = User::whereNull('anonymized_at')
                ->whereRaw('lower(email) = ?', [mb_strtolower((string) $value)])
                ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->getKey()))
                // Akun kata sandi yang belum diverifikasi boleh digantikan pendaftar berikutnya (lihat User::findUnverifiedPasswordAccount).
                ->when($replaceUnverified, fn ($q) => $q->whereNot(fn ($w) => $w->whereNull('email_verified_at')->whereNull('google_sub')->whereNotNull('password')))
                ->exists();

            if ($taken) {
                $fail('Email ini sudah terdaftar. Silakan masuk, atau gunakan Google.');
            }
        };
    }
}
