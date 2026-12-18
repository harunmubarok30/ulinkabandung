@extends('layouts.admin')

@section('title', 'Kelola fasilitas')

@section('admin')
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Fasilitas</h1>
                <p class="mt-1 text-sm text-ink-muted">Fasilitas baru otomatis berstatus &ldquo;belum diketahui&rdquo; di semua tempat. Fasilitas yang sudah diisi pada suatu tempat tidak dapat dihapus.</p>
            </div>
            <a href="{{ route('admin.facilities.create') }}" class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">+ Tambah fasilitas</a>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-line/40 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-surface text-xs uppercase text-ink-muted">
                    <tr><th class="px-4 py-3">Nama</th><th class="hidden px-4 py-3 sm:table-cell">Kode</th><th class="hidden px-4 py-3 sm:table-cell">Kelompok</th><th class="px-4 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-line/30">
                    @forelse ($facilities as $f)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $f->name }}<span class="block font-mono text-xs font-normal text-ink-muted sm:hidden">{{ $f->code }} &middot; {{ $f->group->value }}</span></td>
                            <td class="hidden px-4 py-3 font-mono text-xs text-ink-muted sm:table-cell">{{ $f->code }}</td>
                            <td class="hidden px-4 py-3 sm:table-cell">{{ $f->group->value }}</td>
                            <td class="px-4 py-3"><div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                <a href="{{ route('admin.facilities.edit', $f) }}" class="inline-flex min-h-10 items-center px-1 text-brand underline">Ubah</a>
                                <form method="POST" action="{{ route('admin.facilities.destroy', $f) }}" onsubmit="return confirm(@js('Hapus fasilitas '.$f->name.'?'))">
                                    @csrf @method('DELETE')
                                    <button class="inline-flex min-h-10 items-center px-1 text-red-700 underline">Hapus</button>
                                </form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-ink-muted">Belum ada fasilitas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
