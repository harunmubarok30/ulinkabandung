@extends('layouts.admin')

@section('title', 'Kelola kategori')

@section('admin')
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Kategori</h1>
                <p class="mt-1 text-sm text-stone-500">Kategori yang masih dipakai tempat atau usulan tidak dapat dihapus.</p>
            </div>
            <a href="{{ route('admin.categories.create') }}" class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-700">+ Tambah kategori</a>
        </div>

        <div class="overflow-x-auto rounded-xl border border-stone-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-stone-50 text-xs uppercase text-stone-500">
                    <tr><th class="px-4 py-3">Nama</th><th class="hidden px-4 py-3 sm:table-cell">Kode</th><th class="hidden px-4 py-3 sm:table-cell">Tempat</th><th class="px-4 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    @forelse ($categories as $c)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $c->name }}<span class="block font-mono text-xs font-normal text-stone-500 sm:hidden">{{ $c->code }} &middot; {{ number_format($c->places_count, 0, ',', '.') }} tempat</span></td>
                            <td class="hidden px-4 py-3 font-mono text-xs text-stone-500 sm:table-cell">{{ $c->code }}</td>
                            <td class="hidden px-4 py-3 sm:table-cell">{{ number_format($c->places_count, 0, ',', '.') }}</td>
                            <td class="px-4 py-3"><div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                <a href="{{ route('admin.categories.edit', $c) }}" class="text-amber-700 underline">Ubah</a>
                                <form method="POST" action="{{ route('admin.categories.destroy', $c) }}" onsubmit="return confirm('Hapus kategori {{ $c->name }}?')">
                                    @csrf @method('DELETE')
                                    <button class="text-red-700 underline">Hapus</button>
                                </form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-stone-500">Belum ada kategori.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
