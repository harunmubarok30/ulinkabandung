@extends('layouts.app')

@section('title', 'Tulis postingan')

@section('backWidth', 'max-w-5xl')

@section('content')
    @php
        $viewer = auth()->user();
        $icons = ['cafe' => '☕', 'kuliner' => '🍜', 'wisata' => '⛰️', 'nongkrong' => '🛋️'];
        $tags = ['#KopiBandung', '#KulinerBandung', '#NugasDiBandung', '#WisataBandung', '#NongkrongBandung', '#HiddenGemBDG'];
        $initialPlace = $place ? [
            'slug' => $place->slug, 'name' => $place->name, 'category' => $place->category?->code, 'categoryName' => $place->category?->name,
            'meta' => trim(($place->category?->name ?? '').' · '.($place->district?->name ?? ''), ' ·'), 'cover' => $place->coverPhoto?->thumbUrl() ?? $place->category?->coverUrl(),
        ] : null;
        $card = 'rounded-2xl border border-line/40 bg-white p-4 shadow-2xs sm:p-5';
    @endphp
    <form method="POST" action="{{ route('posts.store') }}" @submit="submit($event)" class="mx-auto max-w-5xl"
        x-data="postComposer(@js([
            'photoUrl' => route('photos.store'),
            'placesUrl' => route('posts.places'),
            'maxPhotos' => \App\Models\Post::MAX_PHOTOS,
            'maxBody' => \App\Models\Post::MAX_BODY,
            'body' => old('body', ''),
            'category' => old('category', $place?->category?->code ?? ''),
            'place' => $initialPlace,
        ]))">
        @csrf
        <template x-for="photo in ready" :key="photo.key"><input type="hidden" name="photo_tokens[]" :value="photo.token"></template>
        <input type="hidden" name="place" :value="place ? place.slug : ''">

        {{-- Bilah aksi atas: tetap terlihat saat menggulir --}}
        <div class="sticky top-[3.6rem] z-20 -mx-4 mb-4 flex items-center justify-between gap-3 border-b border-line/40 bg-surface/95 px-4 py-2.5 backdrop-blur sm:-mx-6 sm:px-6 lg:static lg:mx-0 lg:mb-6 lg:border-0 lg:bg-transparent lg:p-0">
            <div class="flex min-w-0 items-center gap-2">
                <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('posts.index') }}" class="inline-flex min-h-10 items-center gap-1 rounded-full px-2 text-sm font-semibold text-ink-soft hover:bg-surface-low hover:text-ink">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg> Batal
                </a>
                <h1 class="truncate text-lg font-extrabold md:text-2xl">Tulis postingan</h1>
            </div>
            <button type="submit" :disabled="submitting || uploading" class="inline-flex min-h-10 shrink-0 items-center gap-2 rounded-full bg-brand px-5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-strong disabled:opacity-60">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 3 10 14M21 3l-7 18-4-7-7-4 18-7Z"/></svg>
                <span x-text="submitting ? 'Menerbitkan…' : (uploading ? 'Mengunggah…' : 'Bagikan')">Bagikan</span>
            </button>
        </div>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-6">
            <div class="flex min-w-0 flex-col gap-4">
                {{-- Identitas penulis --}}
                <div class="{{ $card }} flex items-center gap-3">
                    <x-user-avatar :user="$viewer" size="size-12" :ring="$viewer->isAdmin()" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-bold">{{ $viewer->name }}</p>
                        <p class="text-xs text-ink-muted">{{ $viewer->isAdmin() ? 'Tayang sebagai Warta Resmi' : 'Tayang di Postingan Komunitas' }}</p>
                    </div>
                    <span class="inline-flex items-center gap-1 rounded-full bg-surface-container px-3 py-1.5 text-xs font-semibold text-ink-soft">
                        <svg class="size-3.5 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg> Publik
                    </span>
                </div>

                {{-- Foto --}}
                <section class="{{ $card }} flex flex-col gap-3" @dragover.prevent @drop.prevent="addFiles($event.dataTransfer.files)">
                    <div class="flex items-center justify-between">
                        <h2 class="flex items-center gap-2 text-base font-bold">
                            <svg class="size-5 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="m21 16-5-5-8 8"/></svg>
                            Foto
                        </h2>
                        <span class="text-xs font-semibold text-ink-muted"><span x-text="photos.filter(p => p.state !== 'error').length">0</span> dari {{ \App\Models\Post::MAX_PHOTOS }} foto</span>
                    </div>
                    <input x-ref="file" id="pilih-foto" type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="addFiles($event.target.files)">

                    <label for="pilih-foto" x-show="photos.length === 0"
                        class="flex aspect-[4/3] cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-line/80 bg-surface-low text-center transition-colors hover:border-brand-container hover:bg-brand-soft/40 sm:aspect-[16/9]">
                        <span class="flex size-14 items-center justify-center rounded-full bg-white text-brand shadow-sm" aria-hidden="true">
                            <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                        </span>
                        <span class="text-sm font-bold text-ink">Tambah foto</span>
                        <span class="px-6 text-xs text-ink-muted">Ketuk untuk memilih, atau seret foto ke sini. JPG, PNG, atau WEBP, maksimal {{ \App\Models\Post::MAX_PHOTOS }} foto. Foto besar diperkecil otomatis.</span>
                    </label>

                    <template x-if="photos.length > 0">
                        <div class="flex flex-col gap-3">
                            <div class="relative aspect-[4/3] overflow-hidden rounded-2xl bg-surface-container sm:aspect-[16/9]">
                                <img :src="photos[0].url" alt="Pratinjau foto sampul" class="size-full object-cover">
                                <span class="absolute left-3 top-3 rounded-full bg-ink/75 px-2.5 py-1 text-[11px] font-bold text-white backdrop-blur">Sampul</span>
                                <template x-if="photos[0].state === 'uploading'">
                                    <span class="absolute inset-0 flex items-center justify-center bg-white/50"><span class="size-8 animate-spin rounded-full border-[3px] border-brand border-t-transparent"></span></span>
                                </template>
                            </div>
                            <ul class="flex gap-2 overflow-x-auto pb-1 no-scrollbar" aria-label="Urutan foto">
                                <template x-for="(photo, i) in photos" :key="photo.key">
                                    <li class="relative size-20 shrink-0 overflow-hidden rounded-xl bg-surface-container ring-2" :class="photo.state === 'error' ? 'ring-red-400' : (i === 0 ? 'ring-brand' : 'ring-transparent')">
                                        <img :src="photo.url" alt="" class="size-full object-cover" :class="photo.state === 'error' ? 'opacity-40' : ''">
                                        <span x-show="photo.state === 'uploading'" class="absolute inset-0 flex items-center justify-center bg-white/50"><span class="size-5 animate-spin rounded-full border-2 border-brand border-t-transparent"></span></span>
                                        <button type="button" @click="remove(i)" class="absolute right-1 top-1 flex size-6 items-center justify-center rounded-full bg-ink/75 text-white" :aria-label="'Hapus foto ' + (i + 1)">
                                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                                        </button>
                                        <div x-show="photo.state !== 'error' && photos.length > 1" class="absolute inset-x-1 bottom-1 flex justify-between">
                                            <button type="button" x-show="i > 0" @click="move(i, -1)" class="flex size-6 items-center justify-center rounded-full bg-white/90 text-ink shadow" :aria-label="'Geser foto ' + (i + 1) + ' ke kiri'">‹</button>
                                            <button type="button" x-show="i < photos.length - 1" @click="move(i, 1)" class="ml-auto flex size-6 items-center justify-center rounded-full bg-white/90 text-ink shadow" :aria-label="'Geser foto ' + (i + 1) + ' ke kanan'">›</button>
                                        </div>
                                    </li>
                                </template>
                                <li x-show="photos.filter(p => p.state !== 'error').length < maxPhotos" class="shrink-0">
                                    <label for="pilih-foto" class="flex size-20 cursor-pointer flex-col items-center justify-center gap-0.5 rounded-xl border-2 border-dashed border-line/80 text-brand hover:bg-brand-soft/40">
                                        <span class="text-xl leading-none" aria-hidden="true">+</span><span class="text-[11px] font-semibold">Tambah</span>
                                    </label>
                                </li>
                            </ul>
                            <template x-for="photo in photos.filter(p => p.state === 'error')" :key="'e' + photo.key">
                                <p class="text-xs text-red-700" role="alert" x-text="photo.error"></p>
                            </template>
                            <p class="text-xs text-ink-muted">Foto pertama menjadi sampul. Gunakan panah untuk mengubah urutan.</p>
                        </div>
                    </template>
                </section>

                {{-- Cerita --}}
                <section class="{{ $card }} flex flex-col gap-2">
                    <div class="flex items-center justify-between">
                        <label for="cerita" class="flex items-center gap-2 text-base font-bold">
                            <svg class="size-5 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16v4Z"/><path d="m13 7 4 4"/></svg>
                            Ulasan
                        </label>
                        <span class="text-xs font-semibold" :class="count > maxBody - 50 ? 'text-brand' : 'text-ink-muted'"><span x-text="count.toLocaleString('id-ID')">0</span> / {{ number_format(\App\Models\Post::MAX_BODY, 0, ',', '.') }}</span>
                    </div>
                    <textarea id="cerita" name="body" x-ref="body" x-model="body" rows="6" maxlength="{{ \App\Models\Post::MAX_BODY }}" required
                        placeholder="Ceritakan suasananya, menu andalan, harga, atau info terbaru tempat ini…"
                        class="w-full resize-y rounded-xl border border-line/60 bg-surface-low px-4 py-3 text-base leading-relaxed focus:border-brand-container focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-container/20 sm:text-[15px]"></textarea>
                    @error('body')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                    <div>
                        <p class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-ink-muted">Tagar populer</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($tags as $tag)
                                <button type="button" @click="insertTag(@js($tag))" class="min-h-9 rounded-full px-3 text-xs font-semibold transition-colors"
                                    :class="body.includes(@js($tag)) ? 'bg-brand text-white' : 'bg-surface-container text-brand hover:bg-brand-soft'">{{ $tag }}</button>
                            @endforeach
                        </div>
                    </div>
                </section>
            </div>

            <div class="flex min-w-0 flex-col gap-4 lg:sticky lg:top-20">
                {{-- Tautkan tempat --}}
                <section class="{{ $card }} flex flex-col gap-3">
                    <h2 class="flex items-center gap-2 text-base font-bold">
                        <svg class="size-5 text-brand" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        Tautkan tempat <span class="text-xs font-normal text-ink-muted">(opsional)</span>
                    </h2>
                    <template x-if="place">
                        <div class="flex items-center gap-3 rounded-xl bg-surface-low p-3">
                            <template x-if="place.cover"><img :src="place.cover" alt="" class="size-12 shrink-0 rounded-lg object-cover"></template>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-bold" x-text="place.name"></p>
                                <p class="truncate text-xs text-ink-muted" x-text="place.meta"></p>
                            </div>
                            <button type="button" @click="clearPlace()" class="flex size-9 shrink-0 items-center justify-center rounded-full text-ink-muted hover:bg-white hover:text-red-700" aria-label="Lepas tautan tempat">
                                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                        </div>
                    </template>
                    <div x-show="!place" class="relative">
                        <label for="cari-tempat" class="sr-only">Cari tempat</label>
                        <input id="cari-tempat" type="search" x-model="query" @input="search()" autocomplete="off" placeholder="Cari nama tempat atau kecamatan…"
                            class="h-11 w-full rounded-xl border border-line/70 bg-white px-4 text-base focus:border-brand-container focus:outline-none focus:ring-2 focus:ring-brand-container/20 sm:text-sm">
                        <p x-show="searching" class="mt-2 text-xs text-ink-muted">Mencari…</p>
                        <ul x-show="results.length" x-cloak class="mt-2 flex max-h-72 flex-col overflow-y-auto rounded-xl border border-line/50 bg-white">
                            <template x-for="p in results" :key="p.slug">
                                <li>
                                    <button type="button" @click="pickPlace(p)" class="flex w-full items-center gap-3 px-3 py-2.5 text-left hover:bg-surface-low">
                                        <template x-if="p.cover"><img :src="p.cover" alt="" class="size-10 shrink-0 rounded-lg object-cover"></template>
                                        <span class="min-w-0"><span class="block truncate text-sm font-semibold" x-text="p.name"></span><span class="block truncate text-xs text-ink-muted" x-text="p.meta"></span></span>
                                    </button>
                                </li>
                            </template>
                        </ul>
                        <p x-show="!searching && query.trim().length >= 2 && !results.length" x-cloak class="mt-2 text-xs text-ink-muted">
                            Tempat belum ditemukan. <a href="{{ route('submissions.create') }}" class="font-semibold text-brand underline">Usulkan tempat baru</a>
                        </p>
                    </div>
                    <p class="text-xs text-ink-muted">Postingan yang menautkan tempat juga tampil di halaman tempat itu.</p>
                </section>

                {{-- Kategori master --}}
                <fieldset class="{{ $card }} flex flex-col gap-2">
                    <legend class="float-left mb-2 text-base font-bold">Kategori</legend>
                    <p class="clear-both -mt-1 text-xs text-ink-muted" x-text="place ? 'Mengikuti kategori tempat yang ditautkan.' : 'Pilih salah satu.'">Pilih salah satu.</p>
                    <div class="grid min-w-0 grid-cols-2 gap-2">
                        @foreach ($categories as $category)
                            <label class="relative" :class="place && category !== @js($category->code) ? 'opacity-40' : ''">
                                <input type="radio" name="category" value="{{ $category->code }}" x-model="category" :disabled="place !== null && category !== @js($category->code)" class="peer sr-only">
                                <span class="flex min-h-14 cursor-pointer items-center gap-2 rounded-xl border border-line/60 bg-white px-3 text-sm font-semibold text-ink-soft transition-colors peer-checked:border-brand peer-checked:bg-brand-soft/60 peer-checked:text-brand peer-focus-visible:ring-2 peer-focus-visible:ring-brand-container hover:bg-surface-low">
                                    <span aria-hidden="true">{{ $icons[$category->code] ?? '📍' }}</span>
                                    <span class="min-w-0 leading-tight">{{ $category->name }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('category')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
                </fieldset>

                <div class="flex items-start gap-3 rounded-2xl bg-brand-soft/70 p-4 text-sm">
                    <span class="text-xl" aria-hidden="true">🛡️</span>
                    <p class="leading-relaxed text-ink-soft"><span class="font-bold text-ink">Pedoman komunitas:</span> bagikan informasi jujur dan foto milik sendiri, hindari SARA dan promosi terselubung. Postingan yang dilaporkan dapat disembunyikan Admin.</p>
                </div>

                <button type="submit" :disabled="submitting || uploading" class="hidden min-h-12 items-center justify-center gap-2 rounded-xl bg-brand px-5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-strong disabled:opacity-60 lg:inline-flex">
                    <span x-text="submitting ? 'Menerbitkan…' : 'Terbitkan ke linimasa'">Terbitkan ke linimasa</span>
                </button>
                <p x-show="error" x-cloak class="text-sm text-red-700" role="alert" x-text="error"></p>
            </div>
        </div>

        <div class="mt-4 lg:hidden">
            <button type="submit" :disabled="submitting || uploading" class="flex min-h-12 w-full items-center justify-center rounded-xl bg-brand px-5 text-sm font-bold text-white shadow-sm transition-colors hover:bg-brand-strong disabled:opacity-60">
                <span x-text="submitting ? 'Menerbitkan…' : 'Terbitkan ke linimasa'">Terbitkan ke linimasa</span>
            </button>
            <p class="mt-2 text-center text-xs text-ink-muted">Postingan langsung tayang dan bisa diapresiasi wargi lain.</p>
        </div>
    </form>
@endsection
