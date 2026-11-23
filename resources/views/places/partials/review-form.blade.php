@php
    $tagLabels = \App\Enums\SuitabilityTag::options();
    $editing = $myReview && $myReview->status === \App\Enums\ReviewStatus::PUBLISHED;
@endphp

@if ($isOwner)
    <p class="rounded-lg bg-stone-50 p-4 text-sm text-stone-600">Pemilik terverifikasi tidak dapat menulis review untuk tempatnya sendiri.</p>
@elseif ($myReview && ! $editing)
    <p class="rounded-lg bg-amber-50 p-4 text-sm text-amber-900">
        Review Anda saat ini
        {{ $myReview->status === \App\Enums\ReviewStatus::UNDER_MODERATION ? 'sedang ditinjau karena dilaporkan' : 'sudah dihapus setelah ditinjau' }}
        sehingga belum dapat diperbarui.
    </p>
@else
    <form method="POST" action="{{ $editing ? route('reviews.update', $myReview) : route('reviews.store', $place) }}"
        class="rounded-xl border border-stone-200 bg-stone-50 p-4"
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
            price: @js($editing && $myReview->price_from ? number_format($myReview->price_from, 0, ',', '.') : ''),
            keep: @js($editing ? $myReview->photos->map(fn ($p) => ['id' => $p->id, 'url' => $p->thumbUrl()])->values() : []),
        })"
        @submit.prevent="submit()">
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="font-semibold">{{ $editing ? 'Perbarui review Anda' : 'Tulis review' }}</h3>
            <p class="text-xs text-stone-500">Cukup ketuk bintang lalu kirim. Detail lain opsional.</p>
        </div>

        <fieldset class="mt-3">
            <legend class="sr-only">Rating</legend>
            <div class="flex gap-1 text-3xl" @mouseleave="hover = 0">
                <template x-for="n in 5" :key="n">
                    <button type="button" @click="setRating(n)" @mouseenter="hover = n" :aria-label="n + ' bintang'" :aria-pressed="rating === n"
                        class="leading-none transition" :class="(hover || rating) >= n ? 'text-amber-500' : 'text-stone-300'">★</button>
                </template>
                <span class="ml-2 self-center text-sm text-stone-500" x-text="rating ? rating + ' dari 5' : 'Pilih rating'"></span>
            </div>
        </fieldset>

        <div class="mt-4 flex flex-col gap-4">
            <fieldset>
                <legend class="mb-1 text-sm font-medium">Cocok untuk (opsional)</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($tagLabels as $value => $label)
                        <button type="button" @click="toggleTag('{{ $value }}')" :aria-pressed="tags.includes('{{ $value }}')"
                            class="rounded-full border px-3 py-1 text-sm"
                            :class="tags.includes('{{ $value }}') ? 'border-amber-400 bg-amber-100 font-semibold text-amber-900' : 'border-stone-300 bg-white hover:bg-stone-50'">{{ $label }}</button>
                    @endforeach
                </div>
            </fieldset>

            @include('places.partials.review-extra-fields', ['wifiModel' => 'wifi', 'priceModel' => 'price'])

            <label class="flex flex-col gap-1 text-sm">
                <span class="font-medium">Ceritakan pengalaman Anda (opsional, 4 karakter sampai 200 kata)</span>
                <textarea x-model="body" rows="4" maxlength="3000" class="rounded-lg border border-stone-300 px-3 py-2" placeholder="Suasananya, makanannya, tempat parkirnya…"></textarea>
                <span class="text-xs" :class="bodyProblem() ? 'text-red-600' : 'text-stone-400'" x-text="words() + ' / 200 kata'"></span>
            </label>

            <div>
                <p class="mb-1 text-sm font-medium">Foto kunjungan (opsional, maks. 5 foto, JPG/PNG/WEBP ≤ 5 MB)</p>
                <p class="mb-2 text-xs text-stone-500">Review dengan minimal satu foto mendapat label &ldquo;Pengunjung Terverifikasi&rdquo;.</p>
                <label x-show="keep.length + photos.length < 5" class="mb-3 inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-stone-300 bg-white px-4 text-sm font-semibold shadow-sm hover:border-amber-400 hover:bg-amber-50 focus-within:ring-2 focus-within:ring-amber-500">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/><path d="M12 4v12M7 9l5-5 5 5"/></svg>
                    Unggah foto
                    <input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="addFiles($event.target.files); $event.target.value = ''">
                </label>
                <div class="flex flex-wrap gap-2">
                    <template x-for="k in keep" :key="'k' + k.id">
                        <div class="relative size-20 overflow-hidden rounded-lg bg-stone-200">
                            <img :src="k.url" alt="" class="size-full object-cover">
                            <button type="button" @click="keep = keep.filter(x => x.id !== k.id)" class="absolute right-0.5 top-0.5 rounded-full bg-black/60 px-1.5 text-xs text-white" aria-label="Hapus foto">×</button>
                        </div>
                    </template>
                    <template x-for="(p, i) in photos" :key="p.key">
                        <div class="relative size-20 overflow-hidden rounded-lg bg-stone-200">
                            <img x-show="p.url" :src="p.url" alt="" class="size-full object-cover">
                            <span x-show="p.state === 'uploading'" class="absolute inset-0 flex items-center justify-center bg-white/70 text-xs">Mengunggah…</span>
                            <span x-show="p.state === 'error'" class="absolute inset-0 flex items-center justify-center bg-red-50 p-1 text-center text-[10px] text-red-700" x-text="p.error"></span>
                            <button type="button" @click="photos.splice(i, 1)" class="absolute right-0.5 top-0.5 rounded-full bg-black/60 px-1.5 text-xs text-white" aria-label="Hapus foto">×</button>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <p x-show="message" x-cloak class="mt-3 text-sm" :class="status === 'error' ? 'text-red-700' : 'text-stone-600'" x-text="message" role="status"></p>

        <div class="mt-4 flex items-center gap-3">
            <button type="submit" :disabled="sending" class="rounded-lg bg-amber-500 px-5 py-2 text-sm font-semibold text-stone-900 hover:bg-amber-400 disabled:opacity-60">
                <span x-text="sending ? 'Mengirim…' : '{{ $editing ? 'Simpan perubahan' : 'Kirim review' }}'"></span>
            </button>
            <button type="button" x-show="status === 'error' && attempts >= 3" x-cloak @click="retryNow()" class="text-sm underline">Coba lagi</button>
        </div>
    </form>
@endif
