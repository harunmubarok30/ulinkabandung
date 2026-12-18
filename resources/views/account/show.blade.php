@extends('layouts.app')

@section('title', 'Akun saya')

@section('backWidth', 'max-w-2xl')

@section('content')
    <div class="mx-auto flex max-w-2xl flex-col gap-6">
        @php($unseenDecisions = $user->unseenSubmissionDecisions())
        <h1 class="text-2xl font-bold">Akun saya</h1>

        @if ($unseenDecisions > 0)
            <a href="{{ route('submissions.index') }}" class="flex items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm hover:bg-amber-100">
                <span><strong>{{ $unseenDecisions }} usulan tempat Anda sudah diputuskan Admin.</strong> Lihat hasilnya di Usulan saya.</span>
                <span class="shrink-0 font-semibold text-brand" aria-hidden="true">&rarr;</span>
            </a>
        @endif

        <nav class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-3 lg:grid-cols-6" aria-label="Pintasan akun">
            @foreach ([['submissions.create', 'Usulkan tempat', []], ['submissions.index', 'Usulan saya', []], ['posts.index', 'Postingan saya', ['saya' => 1]], ['favorites.index', 'Tersimpan', []], ['nearby', 'Terdekat', []], ['help', 'Bantuan', []]] as [$shortcutRoute, $shortcutLabel, $shortcutQuery])
                <a href="{{ route($shortcutRoute, $shortcutQuery) }}" class="flex min-h-11 items-center justify-center rounded-xl border border-line/40 bg-white px-3 font-semibold hover:border-brand-container/60 hover:text-brand">{{ $shortcutLabel }}</a>
            @endforeach
        </nav>

        <section class="flex items-center gap-4 rounded-2xl border border-line/40 bg-white p-5">
            @if ($user->avatar_url)
                <img src="{{ $user->avatar_url }}" alt="" referrerpolicy="no-referrer" class="size-16 rounded-full object-cover">
            @else
                <span class="flex size-16 items-center justify-center rounded-full bg-amber-100 text-2xl font-semibold text-brand">
                    {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                </span>
            @endif
            <dl class="grid gap-1 text-sm">
                <div><dt class="inline text-ink-muted">Nama:</dt> <dd class="inline font-semibold">{{ $user->name }}</dd></div>
                <div><dt class="inline text-ink-muted">Email:</dt> <dd class="inline">{{ $user->email }}</dd></div>
                <div><dt class="inline text-ink-muted">Peran:</dt> <dd class="inline font-semibold">{{ $user->role->value }}</dd></div>
            </dl>
        </section>

        <x-contribution-card :summary="$contribution" class="border border-line/40 shadow-none" />

        <section class="flex flex-col gap-3 rounded-2xl border border-line/40 bg-white p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-bold">Verifikasi dua langkah</h2>
                <p class="mt-1 text-sm text-ink-soft">
                    @if ($user->hasTwoFactorEnabled())
                        Aktif. Login dengan kata sandi meminta kode dari ponsel Anda.
                    @elseif ($user->hasPassword())
                        Belum aktif. Tambahkan kode dari ponsel agar kata sandi yang bocor saja tidak cukup untuk masuk.
                    @else
                        Akun Google: diatur di pengaturan keamanan akun Google Anda.
                    @endif
                </p>
            </div>
            <a href="{{ route('account.security') }}" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-full border border-line/70 px-4 text-sm font-semibold text-brand hover:bg-surface-low">Keamanan akun</a>
        </section>

        <section class="rounded-2xl border border-line/40 bg-white p-5">
            <h2 class="text-lg font-bold">{{ $user->hasPassword() ? 'Ganti kata sandi' : 'Pasang kata sandi' }}</h2>
            <p class="mt-1 text-sm text-ink-soft">
                @if ($user->hasPassword())
                    Anda bisa masuk dengan email dan kata sandi, atau dengan Google.
                @else
                    Akun ini masuk lewat Google. Pasang kata sandi agar bisa juga masuk dengan email {{ $user->email }}.
                @endif
            </p>
            <form method="POST" action="{{ route('account.password') }}" class="mt-4 flex flex-col gap-3 text-sm">
                @csrf
                @method('PUT')
                @if ($user->hasPassword())
                    <label class="flex flex-col gap-1"><span class="font-medium">Kata sandi saat ini</span>
                        <input type="password" name="current_password" required autocomplete="current-password" class="rounded-xl border border-line/70 px-3 py-2"></label>
                @endif
                <x-password-input label="Kata sandi baru" />
                <label class="flex flex-col gap-1"><span class="font-medium">Ulangi kata sandi baru</span>
                    <input type="password" name="password_confirmation" required autocomplete="new-password" class="rounded-xl border border-line/70 px-3 py-2"></label>
                <div><button class="rounded-full bg-brand px-4 py-2 font-semibold text-white hover:bg-brand-strong">Simpan kata sandi</button></div>
            </form>
        </section>

        <section class="rounded-2xl border border-red-200 bg-white p-5" x-data="{ open: {{ $errors->has('confirm') ? 'true' : 'false' }} }">
            <h2 class="text-lg font-bold text-red-700">Hapus akun</h2>
            <p class="mt-1 text-sm text-ink-soft">
                Identitas Anda (nama, email, foto profil, dan ID Google) dihapus dan diganti &ldquo;Pengguna terhapus&rdquo;.
                Favorit, klaim kepemilikan, dan usulan yang masih menunggu tinjauan ikut dihapus.
                Review tetap tampil atas nama &ldquo;Pengguna terhapus&rdquo; kecuali Anda memilih menghapusnya juga.
                Tindakan ini tidak dapat dibatalkan.
            </p>

            <button type="button" x-show="!open" @click="open = true"
                class="mt-4 rounded-xl border border-red-300 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                Saya ingin menghapus akun
            </button>

            <form x-show="open" x-cloak method="POST" action="{{ route('account.destroy') }}" class="mt-4 flex flex-col gap-4">
                @csrf
                @method('DELETE')

                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="delete_reviews" value="1" class="mt-0.5 size-4 rounded border-line/70">
                    <span>Hapus juga semua review &amp; foto saya (rating tempat dihitung ulang).</span>
                </label>

                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Ketik <strong>HAPUS</strong> untuk mengonfirmasi</span>
                    <input type="text" name="confirm" autocomplete="off" required
                        class="rounded-xl border border-line/70 px-3 py-2" placeholder="HAPUS">
                </label>

                <p class="text-xs text-ink-muted">
                    Bila login terakhir Anda lebih dari 15 menit yang lalu, Anda akan diminta masuk ulang lebih dulu.
                </p>

                <div class="flex gap-3">
                    <button type="submit" class="rounded-xl bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">
                        Hapus akun saya
                    </button>
                    <button type="button" @click="open = false" class="rounded-xl px-4 py-2 text-sm hover:bg-surface-container">Batal</button>
                </div>
            </form>
        </section>
    </div>
@endsection
