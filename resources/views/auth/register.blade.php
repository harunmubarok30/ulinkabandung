@extends('layouts.app')

@section('title', 'Daftar')

@section('backWidth', 'max-w-md')

@section('content')
    <div class="mx-auto flex max-w-md flex-col gap-5">
        @if (config('ulinkabandung.email_delivery'))
            <div>
                <h1 class="text-2xl font-bold">Daftar akun</h1>
                <p class="mt-1 text-sm text-ink-muted">
                    @if (config('ulinkabandung.require_email_verification'))
                        Kami mengirim tautan verifikasi ke email Anda. Akun baru bisa masuk setelah tautan itu dibuka.
                    @else
                        Setelah mendaftar, Anda langsung masuk.
                    @endif
                </p>
            </div>

            <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-4 rounded-2xl border border-line/40 bg-white p-5">
                @csrf
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Nama</span>
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="100" autocomplete="name"
                        class="rounded-xl border border-line/70 px-3 py-2">
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Email</span>
                    <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username"
                        class="rounded-xl border border-line/70 px-3 py-2">
                </label>
                <x-password-input />
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Ulangi kata sandi</span>
                    <input type="password" name="password_confirmation" required autocomplete="new-password"
                        class="rounded-xl border border-line/70 px-3 py-2">
                </label>
                <p class="text-xs text-ink-muted">Dengan mendaftar, Anda menyetujui <a href="{{ route('terms') }}" class="font-semibold text-brand underline">Syarat Penggunaan</a> dan <a href="{{ route('privacy') }}" class="font-semibold text-brand underline">Kebijakan Privasi</a>.</p>
                <button class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">Daftar</button>
            </form>

            <a href="{{ route('auth.google') }}" class="rounded-xl border border-line/70 bg-white px-4 py-2 text-center text-sm font-semibold hover:bg-surface-low">
                Daftar dengan Google
            </a>
        @else
            <div>
                <h1 class="text-2xl font-bold">Daftar akun</h1>
                <p class="mt-1 text-sm text-ink-muted">Pendaftaran memakai akun Google, supaya setiap akun memakai email asli milik pendaftarnya.</p>
            </div>

            <section class="flex flex-col gap-3 rounded-2xl border border-line/40 bg-white p-5">
                <a href="{{ route('auth.google') }}" class="rounded-full bg-brand px-4 py-2 text-center text-sm font-semibold text-white hover:bg-brand-strong">
                    Daftar dengan Google
                </a>
                <p class="text-xs text-ink-muted">Dengan mendaftar, Anda menyetujui <a href="{{ route('terms') }}" class="font-semibold text-brand underline">Syarat Penggunaan</a> dan <a href="{{ route('privacy') }}" class="font-semibold text-brand underline">Kebijakan Privasi</a>.</p>
            </section>
        @endif

        <p class="text-center text-sm text-ink-soft">
            Sudah punya akun? <a href="{{ route('login') }}" class="font-semibold text-brand underline">Masuk</a>
        </p>
    </div>
@endsection
