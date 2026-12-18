@extends('layouts.app')

@section('title', 'Keamanan akun')

@section('backWidth', 'max-w-2xl')

@section('content')
    <div class="mx-auto flex max-w-2xl flex-col gap-5">
        <div>
            <h1 class="text-2xl font-bold">Keamanan akun</h1>
            <p class="mt-1 text-sm text-ink-soft">Verifikasi dua langkah (MFA) meminta kode dari ponsel Anda setiap kali masuk dengan kata sandi, sehingga kata sandi yang bocor saja tidak cukup untuk membobol akun.</p>
        </div>

        @if (session('recovery_codes'))
            <section class="rounded-2xl border-2 border-amber-300 bg-amber-50 p-5">
                <h2 class="text-lg font-bold">Simpan kode cadangan ini sekarang</h2>
                <p class="mt-1 text-sm text-ink-soft">Kode ini hanya ditampilkan sekali. Pakai salah satunya bila ponsel hilang; setiap kode berlaku sekali. Simpan di tempat aman, misalnya dicetak atau di pengelola kata sandi.</p>
                <ul class="mt-4 grid grid-cols-2 gap-2 font-mono text-sm sm:grid-cols-4">
                    @foreach (session('recovery_codes') as $code)
                        <li class="rounded-lg bg-white px-3 py-2 text-center ring-1 ring-amber-200">{{ $code }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($user->hasTwoFactorEnabled())
            <section class="rounded-2xl border border-line/40 bg-white p-5">
                <p class="inline-flex items-center gap-1.5 rounded-full bg-open-soft px-3 py-1 text-sm font-bold text-open"><span aria-hidden="true">✓</span> Verifikasi dua langkah aktif</p>
                <p class="mt-2 text-sm text-ink-soft">Aktif sejak {{ $user->two_factor_confirmed_at->translatedFormat('j F Y') }}. Sisa kode cadangan: <strong>{{ $remaining }}</strong> dari {{ \App\Services\TwoFactorService::RECOVERY_CODE_COUNT }}.</p>
            </section>

            <section class="rounded-2xl border border-line/40 bg-white p-5">
                <h2 class="text-lg font-bold">Buat kode cadangan baru</h2>
                <p class="mt-1 text-sm text-ink-soft">Kode lama langsung tidak berlaku. Lakukan bila kode hampir habis atau mungkin dilihat orang lain.</p>
                <form method="POST" action="{{ route('account.security.recovery') }}" class="mt-4 flex flex-col gap-3 text-sm sm:flex-row sm:items-end">
                    @csrf
                    <label class="flex flex-1 flex-col gap-1"><span class="font-medium">Kata sandi saat ini</span>
                        <input type="password" name="current_password" required autocomplete="current-password" class="rounded-xl border border-line/70 px-3 py-2"></label>
                    <button class="rounded-full bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-strong">Buat kode baru</button>
                </form>
            </section>

            @if ($user->mustUseTwoFactor())
                <p class="text-sm text-ink-soft">Verifikasi dua langkah wajib untuk peran {{ $user->role->label() }}, jadi tidak bisa dimatikan.</p>
            @else
                <section class="rounded-2xl border border-red-200 bg-white p-5">
                    <h2 class="text-lg font-bold text-red-700">Matikan verifikasi dua langkah</h2>
                    <p class="mt-1 text-sm text-ink-soft">Setelah dimatikan, akun hanya dilindungi kata sandi.</p>
                    <form method="POST" action="{{ route('account.security.destroy') }}" class="mt-4 flex flex-col gap-3 text-sm sm:flex-row sm:items-end">
                        @csrf
                        @method('DELETE')
                        <label class="flex flex-1 flex-col gap-1"><span class="font-medium">Kata sandi saat ini</span>
                            <input type="password" name="current_password" required autocomplete="current-password" class="rounded-xl border border-line/70 px-3 py-2"></label>
                        <button class="rounded-xl border border-red-300 px-4 py-2 font-semibold text-red-700 hover:bg-red-50">Matikan</button>
                    </form>
                </section>
            @endif
            @error('current_password')
                <p class="text-sm text-red-700">{{ $message }}</p>
            @enderror
        @elseif ($setup)
            <section class="rounded-2xl border border-line/40 bg-white p-5">
                <h2 class="text-lg font-bold">Pasang verifikasi dua langkah</h2>
                <ol class="mt-3 flex list-decimal flex-col gap-2 pl-5 text-sm text-ink-soft">
                    <li>Pasang aplikasi authenticator di ponsel, misalnya Google Authenticator atau Microsoft Authenticator (gratis).</li>
                    <li>Di aplikasi itu, tambah akun dengan memindai kode QR di bawah.</li>
                    <li>Masukkan kode 6 digit yang muncul di aplikasi.</li>
                </ol>
                <div class="mt-4 flex flex-col items-center gap-4 sm:flex-row sm:items-start">
                    <img src="{{ $setup['qr'] }}" alt="Kode QR untuk aplikasi authenticator" width="200" height="200" class="size-48 shrink-0 rounded-xl bg-white p-2 ring-1 ring-line/40">
                    <div class="flex min-w-0 flex-col gap-1 text-sm">
                        <p class="text-ink-soft">Tidak bisa memindai? Ketik kunci ini di aplikasi:</p>
                        <p class="break-all rounded-lg bg-surface-low px-3 py-2 font-mono font-semibold">{{ $setup['secret'] }}</p>
                        <p class="text-xs text-ink-muted">Jangan bagikan kode QR atau kunci ini kepada siapa pun.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('account.security.store') }}" class="mt-5 flex flex-col gap-3 text-sm sm:flex-row sm:items-end">
                    @csrf
                    <label class="flex flex-1 flex-col gap-1"><span class="font-medium">Kode 6 digit dari aplikasi</span>
                        <input type="text" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="16" placeholder="123456"
                            class="rounded-xl border border-line/70 px-3 py-2 tracking-widest"></label>
                    <button class="rounded-full bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-strong">Aktifkan</button>
                </form>
                @error('code')
                    <p class="mt-2 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </section>
        @else
            <section class="rounded-2xl border border-line/40 bg-white p-5 text-sm text-ink-soft">
                <p>Akun ini masuk lewat Google, jadi verifikasi dua langkahnya diatur di akun Google Anda (Kelola Akun Google, lalu Keamanan, lalu Verifikasi 2 Langkah).</p>
                <p class="mt-2">Bila Anda memasang kata sandi di halaman <a href="{{ route('account.show') }}" class="font-semibold text-brand underline">Akun</a>, verifikasi dua langkah untuk login dengan kata sandi bisa dipasang di sini.</p>
            </section>
        @endif
    </div>
@endsection
