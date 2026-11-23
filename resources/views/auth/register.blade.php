@extends('layouts.app')

@section('title', 'Daftar')

@section('content')
    <div class="mx-auto flex max-w-md flex-col gap-5">
        <div>
            <h1 class="text-2xl font-bold">Daftar akun</h1>
            <p class="mt-1 text-sm text-stone-500">
                @if (config('ulinkabandung.require_email_verification'))
                    Kami mengirim tautan verifikasi ke email Anda. Akun baru bisa masuk setelah tautan itu dibuka.
                @else
                    Setelah mendaftar, Anda langsung masuk.
                @endif
            </p>
        </div>

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-4 rounded-xl border border-stone-200 bg-white p-5">
            @csrf
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">Nama</span>
                <input type="text" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name"
                    class="rounded-lg border border-stone-300 px-3 py-2">
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">Email</span>
                <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username"
                    class="rounded-lg border border-stone-300 px-3 py-2">
            </label>
            <x-password-input />
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">Ulangi kata sandi</span>
                <input type="password" name="password_confirmation" required autocomplete="new-password"
                    class="rounded-lg border border-stone-300 px-3 py-2">
            </label>
            <button class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-700">Daftar</button>
        </form>

        <a href="{{ route('auth.google') }}" class="rounded-lg border border-stone-300 bg-white px-4 py-2 text-center text-sm font-semibold hover:bg-stone-50">
            Daftar dengan Google
        </a>

        <p class="text-center text-sm text-stone-600">
            Sudah punya akun? <a href="{{ route('login') }}" class="font-semibold text-amber-700 underline">Masuk</a>
        </p>
    </div>
@endsection
