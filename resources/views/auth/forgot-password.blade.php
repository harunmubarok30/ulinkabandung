@extends('layouts.app')

@section('title', 'Lupa kata sandi')

@section('backWidth', 'max-w-md')

@section('content')
    <div class="mx-auto flex max-w-md flex-col gap-5">
        @if (config('ulinkabandung.email_delivery'))
            <div>
                <h1 class="text-2xl font-bold">Lupa kata sandi</h1>
                <p class="mt-1 text-sm text-ink-muted">Masukkan email akun Anda. Kami kirim tautan untuk membuat kata sandi baru.</p>
            </div>

            <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4 rounded-2xl border border-line/40 bg-white p-5">
                @csrf
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Email</span>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus maxlength="255" autocomplete="username"
                        class="rounded-xl border border-line/70 px-3 py-2">
                </label>
                <button class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">Kirim tautan atur ulang</button>
            </form>

            <p class="text-center text-xs text-ink-muted">Akun yang dibuat dengan Google tetap bisa masuk lewat tombol "Masuk dengan Google".</p>
        @else
            <div>
                <h1 class="text-2xl font-bold">Lupa kata sandi</h1>
                <p class="mt-1 text-sm text-ink-muted">Untuk sementara kami belum bisa mengirim email. Pilih salah satu cara di bawah.</p>
            </div>

            <section class="flex flex-col gap-3 rounded-2xl border border-line/40 bg-white p-5">
                <h2 class="font-bold">Email Anda Gmail?</h2>
                <p class="text-sm text-ink-soft">Masuk dengan Google memakai email yang sama. Akun Anda langsung tersambung ke Google, lalu buat kata sandi baru di halaman <span class="font-semibold">Akun</span> bila masih ingin memakainya.</p>
                <a href="{{ route('auth.google') }}"
                    class="rounded-xl border border-line/70 bg-white px-4 py-2 text-center text-sm font-semibold hover:bg-surface-low">
                    Masuk dengan Google
                </a>
            </section>

            <section class="flex flex-col gap-2 rounded-2xl border border-line/40 bg-white p-5">
                <h2 class="font-bold">Bukan Gmail?</h2>
                <p class="text-sm text-ink-soft">
                    Hubungi Admin UlinKaBandung
                    @if (config('ulinkabandung.contact_email'))
                        di <a href="mailto:{{ config('ulinkabandung.contact_email') }}" class="font-semibold text-brand underline">{{ config('ulinkabandung.contact_email') }}</a>
                    @endif
                    dari email yang terdaftar. Setelah memastikan akun itu milik Anda, Admin memberi tautan untuk membuat kata sandi baru. Tautan berlaku 60 menit dan hanya sekali pakai.
                </p>
                <p class="text-xs text-ink-muted">Admin tidak akan pernah menanyakan kata sandi Anda.</p>
            </section>
        @endif

        <p class="text-center text-sm text-ink-soft">
            Ingat kata sandinya? <a href="{{ route('login') }}" class="font-semibold text-brand underline">Masuk</a>
        </p>
    </div>
@endsection
