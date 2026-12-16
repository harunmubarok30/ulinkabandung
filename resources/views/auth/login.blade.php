@extends('layouts.app')

@section('title', 'Masuk')

@section('backWidth', 'max-w-md')

@section('content')
    <div class="mx-auto flex max-w-md flex-col gap-5">
        <div>
            <h1 class="text-2xl font-bold">Masuk</h1>
            @if ($reauth)
                <p class="mt-1 text-sm text-brand">Demi keamanan, masuk ulang sebelum menghapus akun.</p>
            @endif
        </div>

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4 rounded-2xl border border-line/40 bg-white p-5">
            @csrf
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">Email</span>
                <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                    class="rounded-xl border border-line/70 px-3 py-2">
            </label>
            <div class="flex flex-col gap-1 text-sm">
                <div class="flex items-baseline justify-between gap-3">
                    <label for="login-password" class="font-medium">Kata sandi</label>
                    <a href="{{ route('password.request') }}" class="text-xs font-semibold text-brand underline">Lupa kata sandi?</a>
                </div>
                <input id="login-password" type="password" name="password" required autocomplete="current-password"
                    class="rounded-xl border border-line/70 px-3 py-2">
            </div>
            <button class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">Masuk</button>
        </form>

        @if (config('ulinkabandung.require_email_verification'))
        <details class="rounded-2xl border border-line/40 bg-white p-4 text-sm" @if (session('unverified_email')) open @endif>
            <summary class="cursor-pointer font-medium">Belum menerima email verifikasi?</summary>
            <form method="POST" action="{{ route('verification.send') }}" class="mt-3 flex flex-col gap-3">
                @csrf
                <input type="email" name="email" value="{{ session('unverified_email') ?? old('email') }}" required placeholder="Email yang Anda daftarkan"
                    class="rounded-xl border border-line/70 px-3 py-2">
                <button class="rounded-xl border border-line/70 px-4 py-2 font-semibold hover:bg-surface-low">Kirim ulang email verifikasi</button>
            </form>
        </details>
        @endif

        <div class="flex items-center gap-3 text-xs text-ink-muted"><span class="h-px grow bg-stone-200"></span>atau<span class="h-px grow bg-stone-200"></span></div>

        <a href="{{ route('auth.google', $reauth ? ['ulang' => 1] : []) }}"
            class="rounded-xl border border-line/70 bg-white px-4 py-2 text-center text-sm font-semibold hover:bg-surface-low">
            Masuk dengan Google
        </a>

        <p class="text-center text-sm text-ink-soft">
            Belum punya akun? <a href="{{ route('register') }}" class="font-semibold text-brand underline">Daftar</a>
        </p>
    </div>
@endsection
