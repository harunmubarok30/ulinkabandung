@extends('layouts.admin')

@section('title', 'Kelola pengguna')

@section('admin')
    @php
        $points = config('ulinkabandung.contribution.points');
        $levels = config('ulinkabandung.contribution.levels');
        $levelOf = function (int $pts) use ($levels): string {
            $name = $levels[0][1];
            foreach ($levels as [$min, $label]) {
                if ($pts >= $min) {
                    $name = $label;
                }
            }

            return $name;
        };
        $cards = [
            ['Total pengguna', $stats['total'], '+'.$stats['new30'].' dalam 30 hari terakhir', 'text-ink', 'bg-surface-container'],
            ['Admin aktif', $stats['admins'], 'Minimal satu harus selalu ada', 'text-open', 'bg-open-soft'],
            ['Pemilik tempat', $stats['owners'], 'Peran OWNER', 'text-brand', 'bg-brand-soft'],
            ['Kontributor aktif', $stats['contributors'], 'Punya review tayang atau usulan disetujui', 'text-brand-container', 'bg-amber-100'],
        ];
        $tabs = ['' => 'Semua pengguna'] + collect($roles)->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all();
    @endphp
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="font-heading text-2xl font-extrabold md:text-3xl">Manajemen pengguna &amp; peran</h1>
                <p class="mt-1 max-w-2xl text-sm text-ink-soft">Kelola pengguna, atur peran, tambah akun, atau hapus akun. Minimal satu ADMIN harus selalu ada.</p>
            </div>
            <a href="{{ route('admin.users.create') }}" class="rounded-xl bg-brand px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-brand-strong">+ Tambah pengguna</a>
        </div>

        @if (is_array($resetLink = session('password_reset_link')))
            <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4" x-data="{ copied: false }">
                <p class="font-bold">Tautan atur ulang kata sandi untuk {{ $resetLink['name'] }}</p>
                <p class="mt-1 text-sm text-ink-soft">Berlaku 60 menit dan hanya sekali pakai. Tautan ini hanya tampil sekarang. Kirim langsung ke pemiliknya (mis. lewat WhatsApp) setelah Anda yakin orangnya benar, jangan di grup.</p>
                <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                    <input type="text" readonly value="{{ $resetLink['url'] }}" x-ref="resetUrl" aria-label="Tautan atur ulang kata sandi" @focus="$el.select()"
                        class="grow rounded-xl border border-line/70 bg-white px-3 py-2 font-mono text-xs">
                    <button type="button" class="rounded-xl bg-brand px-4 py-2 text-sm font-bold text-white hover:bg-brand-strong"
                        @click="navigator.clipboard.writeText($refs.resetUrl.value).then(() => copied = true)" x-text="copied ? 'Tersalin' : 'Salin tautan'">Salin tautan</button>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            @foreach ($cards as [$label, $value, $hint, $color, $bar])
                <div class="rounded-2xl border border-line/40 bg-white p-4 shadow-2xs">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-ink-muted">{{ $label }}</p>
                    <p class="mt-1 font-heading text-3xl font-extrabold {{ $color }}">{{ number_format($value, 0, ',', '.') }}</p>
                    <p class="mt-1 text-[11px] text-ink-soft">{{ $hint }}</p>
                    <div class="mt-2 h-1 rounded-full {{ $bar }}"></div>
                </div>
            @endforeach
        </div>

        <div class="grid gap-5 2xl:grid-cols-[minmax(0,1fr)_18rem] 2xl:items-start">
            <div class="flex min-w-0 flex-col gap-4">
                <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-col gap-3 rounded-2xl border border-line/40 bg-white p-3 shadow-2xs sm:flex-row">
                    @if ($roleFilter)<input type="hidden" name="role" value="{{ $roleFilter->value }}">@endif
                    <input type="search" name="q" value="{{ $term }}" placeholder="Cari nama atau email pengguna…" aria-label="Cari pengguna"
                        class="grow rounded-xl border border-line/70 bg-surface-low px-4 py-2.5 text-sm">
                    <button class="rounded-xl bg-brand px-5 py-2.5 text-sm font-bold text-white hover:bg-brand-strong">Cari</button>
                </form>

                <nav class="flex flex-wrap gap-2" aria-label="Saring peran">
                    @foreach ($tabs as $value => $label)
                        @php($on = ($roleFilter?->value ?? '') === (string) $value)
                        <a href="{{ route('admin.users.index', array_filter(['role' => $value, 'q' => $term])) }}" @if ($on) aria-current="page" @endif
                            class="rounded-full px-4 py-2 text-xs font-bold transition-colors {{ $on ? 'bg-ink text-white' : 'bg-white text-ink-soft ring-1 ring-line/60 hover:bg-brand-soft/60' }}">{{ $label }}</a>
                    @endforeach
                </nav>

                <div class="overflow-x-auto rounded-2xl border border-line/40 bg-white shadow-2xs">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-brand-soft/40 text-[10px] uppercase tracking-wider text-ink-muted">
                            <tr>
                                <th class="px-4 py-3">Pengguna &amp; profil</th>
                                <th class="px-4 py-3">Peran &amp; akses</th>
                                <th class="hidden px-4 py-3 md:table-cell">Kontribusi</th>
                                <th class="hidden px-4 py-3 lg:table-cell">Terakhir login</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line/30">
                            @forelse ($users as $u)
                                @php($pts = (int) $u->approved_submissions * $points['submission_approved'] + (int) $u->published_reviews * $points['review_published'])
                                <tr class="align-top">
                                    <td class="px-4 py-3">
                                        <div class="flex items-start gap-3">
                                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-soft font-bold text-brand-container" aria-hidden="true">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                                            <div class="min-w-0">
                                                <p class="font-bold">{{ $u->name }}</p>
                                                <p class="break-all text-xs text-ink-muted">{{ $u->email }}</p>
                                                <p class="mt-0.5 text-[11px] text-ink-muted">Bergabung {{ $u->created_at?->translatedFormat('d M Y') }} &middot; {{ $u->google_sub ? 'Google' : '' }}{{ $u->google_sub && $u->hasPassword() ? ' + ' : '' }}{{ $u->hasPassword() ? 'Kata sandi' : '' }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($u->is(auth()->user()))
                                            <span class="inline-block whitespace-nowrap rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-brand">{{ $u->role->label() }} (Anda)</span>
                                        @else
                                            <form method="POST" action="{{ route('admin.users.role', $u) }}" class="flex flex-col gap-2 sm:flex-row">
                                                @csrf
                                                <select name="role" class="w-full rounded-xl border border-line/70 px-2 py-1.5 text-sm sm:w-auto" aria-label="Peran {{ $u->name }}">
                                                    @foreach ($roles as $role)
                                                        <option value="{{ $role->value }}" @selected($u->role === $role)>{{ $role->label() }}</option>
                                                    @endforeach
                                                </select>
                                                <button class="rounded-xl border border-line/70 px-3 py-1.5 text-sm font-semibold hover:bg-surface-low">Simpan</button>
                                            </form>
                                            @can('createPasswordResetLink', $u)
                                                <form method="POST" action="{{ route('admin.users.password-link', $u) }}" class="mt-1" onsubmit="return confirm(@js('Buat tautan atur ulang kata sandi untuk '.$u->name.'? Pastikan dulu yang meminta benar pemilik akun ini.'))">
                                                    @csrf
                                                    <button class="inline-flex min-h-9 items-center text-xs text-brand underline">Buat tautan atur ulang kata sandi</button>
                                                </form>
                                            @endcan
                                            @if ($u->hasTwoFactorEnabled())
                                                <form method="POST" action="{{ route('admin.users.two-factor', $u) }}" class="mt-1" onsubmit="return confirm(@js('Matikan verifikasi dua langkah '.$u->name.'? Lakukan hanya bila pemiliknya kehilangan ponsel dan kode cadangan.'))">
                                                    @csrf
                                                    <button class="inline-flex min-h-9 items-center text-xs text-brand underline">Reset MFA</button>
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('admin.users.destroy', $u) }}" class="mt-1" onsubmit="return confirm(@js('Hapus akun '.$u->name.'? Identitasnya dianonimkan dan tidak dapat dibatalkan.'))">
                                                @csrf @method('DELETE')
                                                <button class="inline-flex min-h-9 items-center text-xs text-red-700 underline">Hapus akun</button>
                                            </form>
                                        @endif
                                    </td>
                                    <td class="hidden px-4 py-3 md:table-cell">
                                        <p class="text-xs font-bold text-brand">{{ $levelOf($pts) }} &middot; {{ $pts }} poin</p>
                                        <p class="text-[11px] text-ink-soft">{{ $u->published_reviews }} review tayang</p>
                                        <p class="text-[11px] text-ink-soft">{{ $u->approved_submissions }} usulan disetujui</p>
                                    </td>
                                    <td class="hidden px-4 py-3 text-xs text-ink-muted lg:table-cell">{{ $u->last_login_at?->translatedFormat('d M Y H.i') ?? 'belum pernah' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-8 text-center text-ink-muted">Tidak ada pengguna yang cocok.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $users->links() }}
            </div>

            <aside class="rounded-2xl border border-line/40 bg-white p-4 shadow-2xs">
                <h2 class="mb-3 font-bold">Standar tingkat warga</h2>
                <ol class="flex flex-col gap-3 text-sm">
                    @foreach ($levels as $i => [$min, $name])
                        <li class="flex items-start gap-3">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-soft text-[11px] font-bold text-brand-container">L{{ $i + 1 }}</span>
                            <span><strong class="block">{{ $name }}</strong><span class="text-xs text-ink-soft">{{ $min === 0 ? 'Level awal untuk semua pengguna.' : 'Mulai dari '.$min.' poin.' }}</span></span>
                        </li>
                    @endforeach
                </ol>
                <p class="mt-4 rounded-xl bg-surface-low p-3 text-xs text-ink-soft">Poin: {{ $points['submission_approved'] }} per usulan disetujui dan {{ $points['review_published'] }} per review tayang.</p>
            </aside>
        </div>
    </div>
@endsection
