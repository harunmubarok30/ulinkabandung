@extends('layouts.app')

@section('title', 'Atur ulang kata sandi')

@section('backWidth', 'max-w-md')

@section('content')
    <div class="mx-auto flex max-w-md flex-col gap-5">
        <div>
            <h1 class="text-2xl font-bold">Buat kata sandi baru</h1>
            <p class="mt-1 text-sm text-ink-muted">Tautan ini hanya bisa dipakai sekali dan berlaku 60 menit sejak dikirim.</p>
        </div>

        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4 rounded-2xl border border-line/40 bg-white p-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">Email</span>
                <input type="email" name="email" value="{{ old('email', $email) }}" required maxlength="255" autocomplete="username"
                    class="rounded-xl border border-line/70 px-3 py-2">
            </label>
            <x-password-input label="Kata sandi baru" />
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">Ulangi kata sandi baru</span>
                <input type="password" name="password_confirmation" required autocomplete="new-password"
                    class="rounded-xl border border-line/70 px-3 py-2">
            </label>
            <button class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">Simpan kata sandi baru</button>
        </form>

        <p class="text-center text-sm text-ink-soft">
            Tautan kedaluwarsa? <a href="{{ route('password.request') }}" class="font-semibold text-brand underline">Minta tautan baru</a>
        </p>
    </div>
@endsection
