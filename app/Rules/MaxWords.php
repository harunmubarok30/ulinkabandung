<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Membatasi jumlah kata (dipisah spasi apa pun), bukan jumlah karakter. */
class MaxWords implements ValidationRule
{
    public function __construct(private int $max) {}

    public static function count(string $text): int
    {
        $text = trim($text);

        return $text === '' ? 0 : count(preg_split('/\s+/u', $text));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::count($value) > $this->max) {
            $fail('Teks review paling banyak '.$this->max.' kata.');
        }
    }
}
