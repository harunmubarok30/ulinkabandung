@extends('layouts.app')

@section('title', 'Verifikasi dua langkah')

@section('backWidth', 'max-w-md')

@section('content')
    <div class="mx-auto flex max-w-md flex-col gap-5" x-data="{ recovery: false }">
        <div>
            <h1 class="text-2xl font-bold">Verifikasi dua langkah</h1>
            <p class="mt-1 text-sm text-ink-soft" x-show="!recovery">Buka aplikasi authenticator di ponsel Anda, lalu masukkan kode 6 digit untuk UlinKaBandung.</p>
            <p class="mt-1 text-sm text-ink-soft" x-show="recovery" x-cloak>Masukkan salah satu kode cadangan yang Anda simpan saat memasang verifikasi dua langkah. Setiap kode hanya bisa dipakai sekali.</p>
        </div>

        <form method="POST" action="{{ route('two-factor.verify') }}" class="flex flex-col gap-4 rounded-2xl border border-line/40 bg-white p-5">
            @csrf
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium" x-text="recovery ? 'Kode cadangan' : 'Kode 6 digit'">Kode 6 digit</span>
                <input type="text" name="code" required autofocus autocomplete="one-time-code" maxlength="32"
                    :inputmode="recovery ? 'text' : 'numeric'" :placeholder="recovery ? 'xxxx-xxxx-xxxx' : '123456'" inputmode="numeric"
                    class="rounded-xl border border-line/70 px-3 py-2 text-lg tracking-widest">
            </label>
            @error('code')
                <p class="text-sm text-red-700">{{ $message }}</p>
            @enderror
            <button class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">Verifikasi dan masuk</button>
        </form>

        <button type="button" @click="recovery = !recovery" class="self-center text-sm font-semibold text-brand underline"
            x-text="recovery ? 'Pakai kode dari aplikasi authenticator' : 'Ponsel tidak ada? Pakai kode cadangan'">Ponsel tidak ada? Pakai kode cadangan</button>
    </div>
@endsection
