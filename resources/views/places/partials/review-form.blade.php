@php
    $tagLabels = \App\Enums\SuitabilityTag::options();
    $editing = $myReview && $myReview->status === \App\Enums\ReviewStatus::PUBLISHED;
@endphp

@if ($isOwner)
    <p class="rounded-xl bg-surface p-4 text-sm text-ink-soft">Pemilik terverifikasi tidak dapat menulis review untuk tempatnya sendiri.</p>
@elseif ($myReview && ! $editing)
    <p class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
        Review Anda saat ini
        {{ $myReview->status === \App\Enums\ReviewStatus::UNDER_MODERATION ? 'sedang ditinjau karena dilaporkan' : 'sudah dihapus setelah ditinjau' }}
        sehingga belum dapat diperbarui.
    </p>
@else
    <form method="POST" action="{{ $editing ? route('reviews.update', $myReview) : route('reviews.store', $place) }}"
        class="rounded-2xl border border-line/40 bg-surface p-4"
        x-data="reviewForm({
            slug: @js($place->slug),
            action: @js($editing ? route('reviews.update', $myReview) : route('reviews.store', $place)),
            method: @js($editing ? 'PUT' : 'POST'),
            photoUrl: @js(route('photos.store')),
            authed: {{ auth()->check() ? 'true' : 'false' }},
            loginUrl: @js(route('login', ['next' => '/tempat/'.$place->slug.'#review'])),
            rating: {{ $editing ? $myReview->rating : 0 }},
            body: @js($editing ? ($myReview->body ?? '') : ''),
            tags: @js($editing ? $myReview->suitabilities->map(fn ($s) => $s->tag->value)->values() : []),
            wifi: @js($editing ? $myReview->wifi_speed?->value : null),
            socket: @js($editing ? $myReview->has_socket : null),
            price: @js($editing && $myReview->price_from ? number_format($myReview->price_from, 0, ',', '.') : ''),
            keep: @js($editing ? $myReview->photos->map(fn ($p) => ['id' => $p->id, 'url' => $p->thumbUrl()])->values() : []),
        })"
        @submit.prevent="submit()">
        @csrf
        <div x-show="done" x-cloak x-ref="success" tabindex="-1" role="status" class="flex flex-col items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-6 text-center">
            <span class="flex size-12 items-center justify-center rounded-full bg-emerald-600 text-2xl text-white" aria-hidden="true">✓</span>
            <p class="text-lg font-bold text-emerald-900" x-text="message"></p>
            <p x-show="message.includes('terkirim')" class="rounded-full bg-amber-100 px-4 py-1.5 text-sm font-bold text-brand-container">+{{ config('ulinkabandung.contribution.points.review_published') }} poin kontribusi</p>
            <p class="text-sm text-emerald-800">Review Anda sudah tampil di daftar review tempat ini. Setiap pengguna hanya punya satu review per tempat; mengirim lagi akan memperbarui review tersebut.</p>
            <div class="flex flex-wrap justify-center gap-2">
                <a :href="'#review-' + publicId" class="rounded-xl bg-emerald-700 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-800">Lihat review saya</a>
                <button type="button" @click="done = false; message = ''; status = 'idle'" class="rounded-xl border border-emerald-300 bg-white px-4 py-2 text-sm font-semibold text-emerald-900 hover:bg-emerald-100">Ubah review</button>
            </div>
        </div>
        <div x-show="!done">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-semibold" x-text="method === 'PUT' ? 'Perbarui review Anda' : 'Tulis review'">{{ $editing ? 'Perbarui review Anda' : 'Tulis review' }}</h3>
            <p class="text-xs text-ink-muted">Cukup ketuk bintang lalu kirim. Detail lain opsional.</p>
        </div>

        <fieldset class="mt-4 rounded-2xl bg-white p-4 text-center shadow-2xs">
            <legend class="mx-auto px-2 text-[10px] font-bold uppercase tracking-wider text-ink-muted">Beri penilaian menyeluruh</legend>
            <div class="flex justify-center gap-1.5 text-4xl sm:gap-2 sm:text-5xl" @mouseleave="hover = 0">
                <template x-for="n in 5" :key="n">
                    <button type="button" @click="setRating(n)" @mouseenter="hover = n" :aria-label="n + ' bintang'" :aria-pressed="rating === n"
                        class="leading-none transition hover:scale-110" :class="(hover || rating) >= n ? 'text-amber-600' : 'text-stone-300'">★</button>
                </template>
            </div>
            <p class="mx-auto mt-3 w-fit max-w-full rounded-full px-5 py-2 text-sm font-bold" :class="rating ? 'bg-amber-100 text-brand-container' : 'bg-surface-container text-ink-muted'"
                x-text="rating ? ['', 'Kurang', 'Cukup', 'Baik', 'Sangat baik', 'Luar biasa!'][rating] + ' (' + rating + '/5)' : 'Ketuk bintang untuk menilai'"></p>
        </fieldset>

        <div class="mt-4 flex flex-col gap-4">
            <fieldset class="min-w-0 rounded-2xl bg-white p-4 shadow-2xs">
                <legend class="float-left mb-2 w-full text-base font-bold">Cocok untuk apa saja? <span class="text-xs font-normal text-ink-muted">(opsional)</span></legend>
                <div class="clear-both flex flex-wrap gap-2">
                    @foreach ($tagLabels as $value => $label)
                        <button type="button" @click="toggleTag('{{ $value }}')" :aria-pressed="tags.includes('{{ $value }}')"
                            class="min-h-9 rounded-full border px-3 py-1.5 text-sm"
                            :class="tags.includes('{{ $value }}') ? 'border-amber-400 bg-amber-100 font-semibold text-amber-900' : 'border-line/70 bg-white hover:bg-surface-low'">{{ $label }}</button>
                    @endforeach
                </div>
            </fieldset>

            <div class="flex flex-col gap-4 rounded-2xl bg-white p-4 shadow-2xs">
                @include('places.partials.review-extra-fields', ['wifiModel' => 'wifi', 'priceModel' => 'price', 'socketModel' => 'socket'])
            </div>

            <label class="flex flex-col gap-1 rounded-2xl bg-white p-4 text-sm shadow-2xs">
                <span class="text-base font-bold">Ceritakan pengalamanmu <span class="text-xs font-normal text-ink-muted">(opsional, 4 karakter sampai 200 kata)</span></span>
                <textarea x-model="body" rows="4" maxlength="3000" class="rounded-xl border border-line/70 px-3 py-2" placeholder="Suasananya, makanannya, tempat parkirnya…"></textarea>
                <span class="text-xs" :class="bodyProblem() ? 'text-red-600' : 'text-ink-muted'" x-text="words() + ' / 200 kata'"></span>
            </label>

            <div class="rounded-2xl bg-white p-4 shadow-2xs">
                <p class="mb-1 text-base font-bold">Lampirkan foto</p>
                <p class="mb-1 text-sm font-medium">Foto kunjungan (opsional, maks. 5 foto JPG/PNG/WEBP; foto besar dari HP diperkecil otomatis)</p>
                <p class="mb-2 text-xs text-ink-muted">Review dengan minimal satu foto mendapat label &ldquo;Pengunjung Terverifikasi&rdquo;.</p>
                <label x-show="keep.length + photos.length < 5" class="mb-3 inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border border-line/70 bg-white px-4 text-sm font-semibold shadow-sm hover:border-amber-400 hover:bg-amber-50 focus-within:ring-2 focus-within:ring-amber-500">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/><path d="M12 4v12M7 9l5-5 5 5"/></svg>
                    Unggah foto
                    <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="addFiles($event.target.files); $event.target.value = ''">
                </label>
                <div class="flex flex-wrap gap-2">
                    <template x-for="k in keep" :key="'k' + k.id">
                        <div class="relative size-20 overflow-hidden rounded-xl bg-stone-200">
                            <img :src="k.url" alt="" class="size-full object-cover">
                            <button type="button" @click="keep = keep.filter(x => x.id !== k.id)" class="absolute right-0.5 top-0.5 rounded-full bg-black/60 px-1.5 text-xs text-white" aria-label="Hapus foto">×</button>
                        </div>
                    </template>
                    <template x-for="(p, i) in photos" :key="p.key">
                        <div class="relative size-20 overflow-hidden rounded-xl bg-stone-200">
                            <img x-show="p.url" :src="p.url" alt="" class="size-full object-cover">
                            <span x-show="p.state === 'uploading'" class="absolute inset-0 flex items-center justify-center bg-white/70 text-xs">Mengunggah…</span>
                            <span x-show="p.state === 'error'" class="absolute inset-0 flex items-center justify-center bg-red-50 p-1 text-center text-[10px] text-red-700" x-text="p.error"></span>
                            <button type="button" @click="photos.splice(i, 1)" class="absolute right-0.5 top-0.5 rounded-full bg-black/60 px-1.5 text-xs text-white" aria-label="Hapus foto">×</button>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <label class="mt-4 flex items-start gap-3 rounded-2xl bg-amber-50 p-4 text-sm">
            <input type="checkbox" x-model="agree" class="mt-0.5 size-5 shrink-0 rounded accent-amber-700">
            <span>Saya menyatakan bahwa review ini dibuat secara objektif berdasarkan pengalaman pribadi dan mematuhi panduan komunitas UlinKaBandung.</span>
        </label>

        <p x-show="message" x-cloak class="mt-3 text-sm" :class="status === 'error' ? 'text-red-700' : 'text-ink-soft'" x-text="message" role="status"></p>

        <div class="mt-4 flex items-center gap-3">
            <button type="submit" :disabled="sending" class="w-full rounded-xl bg-brand px-5 py-3 text-sm font-bold text-white shadow-sm hover:bg-brand-strong disabled:opacity-60 sm:w-auto">
                <span x-text="sending ? 'Mengirim…' : (method === 'PUT' ? 'Simpan perubahan' : 'Kirim review')"></span>
            </button>
            <button type="button" x-show="status === 'error' && attempts >= 3" x-cloak @click="retryNow()" class="text-sm underline">Coba lagi</button>
        </div>
        </div>
    </form>
@endif
