@extends('layouts.admin')

@section('title', 'Kelola kecamatan')

@section('admin')
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Kecamatan</h1>
                <p class="mt-1 text-sm text-ink-muted">Batas wilayah dipakai untuk menentukan kecamatan dari pin peta dan tidak boleh tumpang tindih dengan kecamatan lain. Wilayah di sekitarnya (maks. 12 km, plus Lembang dan Subang) dicakup zona otomatis "Sekitar Bandung Raya". Kecamatan yang masih dipakai tempat atau usulan tidak dapat dihapus.</p>
            </div>
            <a href="{{ route('admin.districts.create') }}" class="rounded-full bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-strong">+ Tambah kecamatan</a>
        </div>

        <div class="overflow-x-auto rounded-2xl border border-line/40 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-surface text-xs uppercase text-ink-muted">
                    <tr><th class="px-4 py-3">Nama</th><th class="hidden px-4 py-3 sm:table-cell">Kode BPS</th><th class="hidden px-4 py-3 sm:table-cell">Tempat</th><th class="px-4 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-line/30">
                    @forelse ($districts as $d)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $d->name }}<span class="block font-mono text-xs font-normal text-ink-muted sm:hidden">{{ $d->bps_code }} &middot; {{ number_format($d->places_count, 0, ',', '.') }} tempat</span></td>
                            <td class="hidden px-4 py-3 font-mono text-xs text-ink-muted sm:table-cell">{{ $d->bps_code }}</td>
                            <td class="hidden px-4 py-3 sm:table-cell">{{ number_format($d->places_count, 0, ',', '.') }}</td>
                            <td class="px-4 py-3"><div class="flex items-center justify-end gap-3 whitespace-nowrap">
                                @if ($d->bps_code === config('ulinkabandung.nearby_zone_code'))
                                    <span class="whitespace-normal text-right text-xs text-ink-muted">Zona otomatis (dihitung dari kecamatan lain)</span>
                                @else
                                    <a href="{{ route('admin.districts.edit', $d) }}" class="inline-flex min-h-10 items-center px-1 text-brand underline">Ubah</a>
                                    <form method="POST" action="{{ route('admin.districts.destroy', $d) }}" onsubmit="return confirm('Hapus kecamatan {{ e($d->name) }}?')">
                                        @csrf @method('DELETE')
                                        <button class="inline-flex min-h-10 items-center px-1 text-red-700 underline">Hapus</button>
                                    </form>
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-8 text-center text-ink-muted">Belum ada kecamatan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
