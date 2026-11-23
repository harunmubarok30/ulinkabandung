@extends('layouts.app')

@section('title', 'Masuk')

@section('content')
    <div class="mx-auto flex max-w-md flex-col gap-5">
        <div>
            <h1 class="text-2xl font-bold">Masuk</h1>
            @if ($reauth)
                <p class="mt-1 text-sm text-amber-700">Demi keamanan, masuk ulang sebelum menghapus akun.</p>
            @endif
        </div>

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4 rounded-xl border border-stone-200 bg-white p-5">
            @csrf
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">Email</span>
                <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                    class="rounded-lg border border-stone-300 px-3 py-2">
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">Kata sandi</span>
                <input type="password" name="password" required autocomplete="current-password"
                    class="rounded-lg border border-stone-300 px-3 py-2">
            </label>
            <button class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-700">Masuk</button>
        </form>

        @if (config('ulinkabandung.require_email_verification'))
        <details class="rounded-xl border border-stone-200 bg-white p-4 text-sm" @if (session('unverified_email')) open @endif>
            <summary class="cursor-pointer font-medium">Belum menerima email verifikasi?</summary>
            <form method="POST" action="{{ route('verification.send') }}" class="mt-3 flex flex-col gap-3">
                @csrf
                <input type="email" name="email" value="{{ session('unverified_email') ?? old('email') }}" required placeholder="Email yang Anda daftarkan"
                    class="rounded-lg border border-stone-300 px-3 py-2">
                <button class="rounded-lg border border-stone-300 px-4 py-2 font-semibold hover:bg-stone-50">Kirim ulang email verifikasi</button>
            </form>
        </details>
        @endif

        <div class="flex items-center gap-3 text-xs text-stone-400"><span class="h-px grow bg-stone-200"></span>atau<span class="h-px grow bg-stone-200"></span></div>

        <a href="{{ route('auth.google', $reauth ? ['ulang' => 1] : []) }}"
            class="rounded-lg border border-stone-300 bg-white px-4 py-2 text-center text-sm font-semibold hover:bg-stone-50">
            Masuk dengan Google
        </a>

        <p class="text-center text-sm text-stone-600">
            Belum punya akun? <a href="{{ route('register') }}" class="font-semibold text-amber-700 underline">Daftar</a>
        </p>
    </div>
@endsection
