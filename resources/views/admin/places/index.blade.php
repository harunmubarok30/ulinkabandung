@extends('layouts.admin')

@section('title', 'Kelola tempat')

@section('admin')
    @php($badge = ['DRAFT' => 'bg-surface-container text-ink-soft', 'ACTIVE' => 'bg-emerald-100 text-emerald-800', 'CLOSED' => 'bg-red-100 text-red-800'])
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Kelola tempat</h1>
                <p class="mt-1 text-sm text-ink-muted">Tambah tempat, ubah informasi, dan atur status. Tempat yang sudah punya review atau usulan tidak dapat dihapus; cukup ditutup (CLOSED).</p>
            </div>
            <a href="{{ route('admin.places.create') }}" class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">+ Tambah tempat</a>
        </div>

        <form method="GET" action="{{ route('admin.places.index') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-line/40 bg-white p-4 text-sm">
            <label class="flex grow flex-col gap-1"><span class="font-medium">Nama</span>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="rounded-xl border border-line/70 px-3 py-2"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">Status</span>
                <select name="status" class="rounded-xl border border-line/70 px-3 py-2">
                    <option value="">Semua</option>
                    @foreach (['DRAFT', 'ACTIVE', 'CLOSED'] as $st)<option value="{{ $st }}" @selected($filters['status'] === $st)>{{ $st }}</option>@endforeach
                </select></label>
            <label class="flex flex-col gap-1"><span class="font-medium">Kategori</span>
                <select name="category" class="rounded-xl border border-line/70 px-3 py-2"><option value="">Semua</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}" @selected($filters['category'] === $c->id)>{{ $c->name }}</option>@endforeach
                </select></label>
            <label class="flex flex-col gap-1"><span class="font-medium">Kecamatan</span>
                <select name="district" class="rounded-xl border border-line/70 px-3 py-2"><option value="">Semua</option>
                    @foreach ($districts as $d)<option value="{{ $d->id }}" @selected($filters['district'] === $d->id)>{{ $d->name }}</option>@endforeach
                </select></label>
            <button class="rounded-full bg-brand px-4 py-2 font-semibold text-white">Saring</button>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-line/40 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-surface text-xs uppercase text-ink-muted">
                    <tr><th class="px-4 py-3">Tempat</th><th class="hidden px-4 py-3 sm:table-cell">Kategori · Kecamatan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-line/30">
                    @forelse ($places as $p)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $p->name }}</td>
                            <td class="hidden px-4 py-3 text-ink-muted sm:table-cell">{{ $p->category->name }} &middot; {{ $p->district->name }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badge[$p->status->value] }}">{{ $p->status->value }}</span></td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-3">
                                    <a href="{{ route('admin.places.edit', $p) }}" class="inline-flex min-h-10 items-center px-1 text-brand underline">Ubah</a>
                                    <form method="POST" action="{{ route('admin.places.destroy', $p) }}" onsubmit="return confirm('Hapus permanen {{ e($p->name) }}?')">
                                        @csrf @method('DELETE')
                                        <button class="inline-flex min-h-10 items-center px-1 text-red-700 underline">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-ink-muted">Tidak ada tempat yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $places->links() }}
    </div>
@endsection
