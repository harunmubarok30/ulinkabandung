@props(['name' => 'password', 'label' => 'Kata sandi', 'autocomplete' => 'new-password'])

{{-- Kolom kata sandi baru dengan daftar syarat yang berubah hijau saat terpenuhi (sama dengan Password::defaults() di AppServiceProvider). --}}
<div x-data="{ v: '' }" class="flex flex-col gap-1.5 text-sm">
    <label class="flex flex-col gap-1">
        <span class="font-medium">{{ $label }}</span>
        <input type="password" name="{{ $name }}" x-model="v" required autocomplete="{{ $autocomplete }}"
            aria-describedby="{{ $name }}-syarat" class="rounded-lg border border-stone-300 px-3 py-2">
    </label>
    <ul id="{{ $name }}-syarat" class="grid gap-0.5 text-xs">
        <li :class="v.length >= 10 ? 'text-emerald-700' : 'text-stone-500'">
            <span aria-hidden="true" x-text="v.length >= 10 ? '✓' : '○'">○</span> Minimal 10 karakter
        </li>
        <li :class="/\p{Lu}/u.test(v) ? 'text-emerald-700' : 'text-stone-500'">
            <span aria-hidden="true" x-text="/\p{Lu}/u.test(v) ? '✓' : '○'">○</span> Huruf besar (A–Z)
        </li>
        <li :class="/\p{Ll}/u.test(v) ? 'text-emerald-700' : 'text-stone-500'">
            <span aria-hidden="true" x-text="/\p{Ll}/u.test(v) ? '✓' : '○'">○</span> Huruf kecil (a–z)
        </li>
        <li :class="/\p{N}/u.test(v) ? 'text-emerald-700' : 'text-stone-500'">
            <span aria-hidden="true" x-text="/\p{N}/u.test(v) ? '✓' : '○'">○</span> Angka (0–9)
        </li>
        <li :class="/[\p{P}\p{S}]/u.test(v) ? 'text-emerald-700' : 'text-stone-500'">
            <span aria-hidden="true" x-text="/[\p{P}\p{S}]/u.test(v) ? '✓' : '○'">○</span> Simbol (contoh: ! @ # $ %)
        </li>
        <li class="text-stone-400">Contoh: Bandung#2026! &middot; frasa panjang lebih kuat. Jangan sama dengan email.</li>
    </ul>
</div>
