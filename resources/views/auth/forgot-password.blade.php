@extends('layouts.app')

@section('title', 'Lupa kata sandi')

@section('backWidth', 'max-w-md')

@section('content')
    <div class="mx-auto flex max-w-md flex-col gap-5">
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

        <p class="text-center text-sm text-ink-soft">
            Ingat kata sandinya? <a href="{{ route('login') }}" class="font-semibold text-brand underline">Masuk</a>
        </p>
    </div>
@endsection
