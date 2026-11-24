{{-- Foto resmi tempat: sampul + galeri. Hanya pemilik terverifikasi dan Admin (PlacePolicy::managePhotos). --}}
@php
    $officialPhotos = $place->officialPhotos()->get();
    $maxPhotos = \App\Services\PlacePhotoService::maxPerPlace();
    $roomLeft = max(0, $maxPhotos - $officialPhotos->count());
@endphp
<section id="foto-tempat" class="rounded-2xl border border-line/40 bg-white p-5" aria-labelledby="judul-foto-tempat">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="judul-foto-tempat" class="text-lg font-bold">Foto tempat</h2>
        <p class="text-xs text-ink-muted">{{ $officialPhotos->count() }} dari {{ $maxPhotos }} foto &middot; foto pertama menjadi sampul</p>
    </div>
    <p class="mt-1 text-sm text-ink-soft">Foto resmi dari pengelola. Tampil di halaman tempat dan sebagai sampul kartu. Foto dari pengunjung tetap terpisah di review.</p>

    @if ($officialPhotos->isEmpty())
        <p class="mt-4 rounded-xl border border-dashed border-line/70 p-5 text-center text-sm text-ink-muted">Belum ada foto resmi. Kartu tempat ini memakai ilustrasi kategori.</p>
    @else
        <ul class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach ($officialPhotos as $photo)
                <li class="flex flex-col gap-2">
                    <a href="{{ $photo->url() }}" target="_blank" rel="noopener" class="relative block aspect-[4/3] overflow-hidden rounded-xl bg-surface-container">
                        <img src="{{ $photo->thumbUrl() }}" alt="Foto {{ $place->name }} nomor {{ $photo->position }}" loading="lazy" class="size-full object-cover">
                        @if ($photo->position === 1)
                            <span class="absolute left-2 top-2 rounded bg-brand px-2 py-0.5 text-[10px] font-bold text-white">Sampul</span>
                        @endif
                    </a>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        @if ($photo->position !== 1)
                            <form method="POST" action="{{ route('place-photos.cover', [$place, $photo]) }}">
                                @csrf
                                <button type="submit" class="rounded-full border border-line/70 px-3 py-1.5 font-semibold text-ink-soft hover:bg-surface-low">Jadikan sampul</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('place-photos.destroy', [$place, $photo]) }}" onsubmit="return confirm('Hapus foto ini dari tempat?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-full px-3 py-1.5 font-semibold text-red-700 hover:bg-red-50">Hapus</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($roomLeft > 0)
        <form method="POST" action="{{ route('place-photos.store', $place) }}" enctype="multipart/form-data" class="mt-5 flex flex-col gap-3 border-t border-line/30 pt-4">
            @csrf
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-semibold">Tambah foto <span class="font-normal text-ink-muted">(JPG, PNG, atau WEBP; foto besar diperkecil otomatis; sisa {{ $roomLeft }})</span></span>
                <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required data-shrink-images>
            </label>
            @error('photos')<p class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            @error('photos.*')<p class="text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
            <p class="text-xs text-ink-muted">Data lokasi (EXIF/GPS) di foto dihapus otomatis dan ukurannya dikecilkan.</p>
            <div><button type="submit" class="rounded-full bg-brand px-5 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-brand-strong">Unggah foto</button></div>
        </form>
    @else
        <p class="mt-5 border-t border-line/30 pt-4 text-sm text-ink-muted">Batas {{ $maxPhotos }} foto tercapai. Hapus foto lama untuk menambah yang baru.</p>
    @endif
</section>
