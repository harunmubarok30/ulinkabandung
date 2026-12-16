@extends('layouts.app')

@section('title', 'Usulkan tempat')

@section('backWidth', 'max-w-3xl')

@section('content')
    @php($days = \App\Models\Place::dayNames())
    <div class="mx-auto flex max-w-3xl flex-col gap-5">
        <div>
            <h1 class="text-2xl font-bold">Usulkan tempat baru</h1>
            <p class="mt-1 text-sm text-ink-muted">Tempat dan review Anda tayang setelah ditinjau Admin (target 3 hari). Satu akun maksimal 5 usulan yang menunggu tinjauan.</p>
        </div>

        <form method="POST" action="{{ route('submissions.store') }}" enctype="multipart/form-data" class="flex flex-col gap-5"
            x-data="submissionForm({
                lat: {{ $lat }}, lng: {{ $lng }}, name: @js($prefillName),
                checkUrl: @js(route('submissions.duplicates')),
            })"
            @submit.prevent="submit($el)">
            @csrf
            <input type="hidden" name="submission_key" :value="key">
            <input type="hidden" name="lat" :value="lat">
            <input type="hidden" name="lng" :value="lng">

            <section class="rounded-2xl border border-line/40 bg-white p-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                        <span class="font-medium">Nama tempat</span>
                        <input type="text" name="name" x-model="name" @input="check(); saveDraft()" required minlength="3" maxlength="150" class="rounded-xl border border-line/70 px-3 py-2">
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">Kategori</span>
                        <select name="category_id" x-model="categoryId" @change="saveDraft()" required class="rounded-xl border border-line/70 px-3 py-2">
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">Alamat (opsional)</span>
                        <input type="text" name="address" x-model="address" @input="saveDraft()" maxlength="255" class="rounded-xl border border-line/70 px-3 py-2">
                    </label>
                </div>

                <div class="mt-4">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-medium">Letakkan pin di lokasi tempat</p>
                        <button type="button" @click="locate()" class="rounded-xl border border-line/70 px-3 py-2 text-sm hover:bg-surface-low">Gunakan lokasi saya</button>
                    </div>
                    <div id="pin-map" data-lat="{{ $lat }}" data-lng="{{ $lng }}" data-zoom="13" class="z-0 h-64 w-full overflow-hidden rounded-xl border border-line/40"></div>
                    <p class="mt-2 text-sm" x-cloak>
                        <span x-show="inCity && zone === 'inside'" class="text-emerald-700">Kecamatan terdeteksi: <strong x-text="district ?? '…'"></strong></span>
                        <span x-show="inCity && zone === 'nearby'" class="block rounded-xl bg-amber-50 p-2 text-amber-900">&#9888; <strong>Di luar Kota Bandung.</strong> <span x-text="zoneMessage"></span></span>
                        <span x-show="!inCity" class="block rounded-xl bg-red-50 p-2 text-red-800">&#9940; <span x-text="zoneMessage"></span></span>
                    </p>
                </div>

                {{-- Sama persis di lokasi yang sama: tidak bisa diusulkan lagi. --}}
                <div x-show="blocking.length" x-cloak class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900" role="alert">
                    <p class="font-semibold">&#9940; Tempat ini sudah ada, tidak perlu diusulkan lagi</p>
                    <ul class="mt-2 flex flex-col gap-2">
                        <template x-for="c in blocking" :key="c.type + c.id">
                            <li class="flex flex-wrap items-center justify-between gap-2">
                                <span>
                                    <span x-text="c.name" class="font-medium"></span> · <span x-text="c.category"></span> · <span x-text="c.distance_m + ' m dari pin'"></span>
                                    <span x-show="c.type === 'place'" class="block text-xs text-red-800">Sudah terdaftar. Beri review di halamannya, atau klaim bila Anda pemiliknya.</span>
                                    <span x-show="c.type === 'submission'" class="block text-xs text-red-800">Sudah diusulkan dan sedang ditinjau Admin. Tunggu hasilnya.</span>
                                </span>
                                <a x-show="c.url" :href="c.url" class="inline-flex min-h-10 items-center rounded-xl bg-red-700 px-3 text-xs font-semibold text-white hover:bg-red-800">Buka halaman tempat</a>
                            </li>
                        </template>
                    </ul>
                    <p class="mt-2 text-xs">Salah lokasi? Geser pin ke titik tempat yang benar.</p>
                </div>

                {{-- Mirip, atau nama sama di lokasi lain: peringatan saja. --}}
                <div x-show="!blocking.length && warnings.length" x-cloak class="mt-4 rounded-xl bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                    <p class="font-semibold">Maksudmu tempat ini?</p>
                    <ul class="mt-2 flex flex-col gap-1">
                        <template x-for="c in warnings" :key="c.type + c.id">
                            <li class="flex flex-wrap items-center justify-between gap-2">
                                <span>
                                    <span x-text="c.name" class="font-medium"></span> · <span x-text="c.category"></span>
                                    · <span x-text="c.distance_m >= 1000 ? (c.distance_m / 1000).toFixed(1).replace('.', ',') + ' km' : c.distance_m + ' m'"></span><span x-show="c.district" x-text="' · ' + c.district"></span>
                                    <span x-show="c.type === 'submission'"> (usulan menunggu)</span>
                                    <span x-show="!c.nearby" class="block text-xs text-brand">Nama sama di lokasi lain. Pastikan pin Anda benar, atau lanjutkan bila ini cabang yang berbeda.</span>
                                </span>
                                <a x-show="c.url" :href="c.url" class="rounded border border-amber-400 px-2 py-0.5 text-xs font-semibold">Ya, ini tempatnya</a>
                            </li>
                        </template>
                    </ul>
                    <label class="mt-3 flex items-center gap-2"><input type="checkbox" x-model="notDuplicate" class="size-4"> Bukan, ini tempat lain, tetap usulkan</label>
                </div>
            </section>

            <section class="rounded-2xl border border-line/40 bg-white p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-lg font-bold">Jam buka (opsional)</h2>
                    <button type="button" @click="addHour()" class="rounded-xl border border-line/70 px-3 py-2 text-sm hover:bg-surface-low">+ Tambah rentang</button>
                </div>
                <div class="flex flex-col gap-2">
                    <template x-for="(h, i) in hours" :key="i">
                        <div class="flex flex-wrap items-center gap-2">
                            <select :name="'opening_hours[' + i + '][weekday]'" x-model.number="h.weekday" class="rounded-xl border border-line/70 px-2 py-2 text-sm">
                                @foreach ($days as $iso => $day)
                                    <option value="{{ $iso }}">{{ $day }}</option>
                                @endforeach
                            </select>
                            <input type="hidden" :name="'opening_hours[' + i + '][opens_at]'" :value="opens(h)">
                            <input type="hidden" :name="'opening_hours[' + i + '][closes_at]'" :value="closes(h)">
                            <template x-if="!h.all"><span class="flex items-center gap-1 text-sm"><input type="time" x-model="h.opens_at" required class="rounded-xl border border-line/70 px-2 py-1.5"> – <input type="time" x-model="h.closes_at" required class="rounded-xl border border-line/70 px-2 py-1.5"></span></template>
                            <span x-show="h.all" class="text-sm text-ink-soft">24 jam</span>
                            <label class="flex items-center gap-1 text-xs"><input type="checkbox" x-model="h.all" class="size-4"> 24 jam</label>
                            <button type="button" @click="removeHour(i)" class="min-h-10 px-2 text-sm text-red-600">Hapus</button>
                        </div>
                    </template>
                </div>

                <h2 class="mb-2 mt-5 text-lg font-bold">Fasilitas yang tersedia (opsional)</h2>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($facilities as $f)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="facility_codes[]" value="{{ $f->code }}" class="size-4 rounded"> {{ $f->name }}</label>
                    @endforeach
                </div>
            </section>

            {{-- Review pengusul: disimpan bersama usulan, tayang setelah Admin menyetujui usulan. --}}
            <section class="rounded-2xl border border-line/40 bg-white p-5" x-show="!isOwner" :aria-hidden="isOwner">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="text-lg font-bold">Review Anda (opsional)</h2>
                    <p class="text-xs text-ink-muted">Pernah ke sini? Tulis review sekarang; tayang bersama tempat setelah disetujui Admin.</p>
                </div>

                <input type="hidden" name="review_rating" :value="reviewRating || ''" :disabled="isOwner">
                <div class="mt-3 flex gap-1 text-3xl" @mouseleave="reviewHover = 0" role="group" aria-label="Rating">
                    <template x-for="n in 5" :key="n">
                        <button type="button" @click="reviewRating = (reviewRating === n ? 0 : n)" @mouseenter="reviewHover = n" :aria-label="n + ' bintang'" :aria-pressed="reviewRating === n"
                            class="px-1 leading-none transition" :class="(reviewHover || reviewRating) >= n ? 'text-amber-500' : 'text-stone-300'">★</button>
                    </template>
                    <span class="ml-2 self-center text-sm text-ink-muted" x-text="reviewRating ? reviewRating + ' dari 5' : 'Ketuk bintang untuk memberi rating'"></span>
                </div>

                <div x-show="reviewRating > 0" x-cloak class="mt-4 flex flex-col gap-4">
                    <fieldset>
                        <legend class="mb-1 text-sm font-medium">Cocok untuk (opsional)</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Enums\SuitabilityTag::options() as $value => $label)
                                <label class="cursor-pointer">
                                    <input type="checkbox" name="review_suitability[]" value="{{ $value }}" :disabled="isOwner || reviewRating === 0" class="peer sr-only">
                                    <span class="inline-flex min-h-10 items-center rounded-full border border-line/70 bg-white px-3.5 py-1 text-sm peer-checked:border-amber-400 peer-checked:bg-amber-100 peer-checked:font-semibold peer-checked:text-amber-900 peer-focus-visible:ring-2 peer-focus-visible:ring-amber-500">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    @include('places.partials.review-extra-fields', [
                        'wifiModel' => 'reviewWifi', 'priceModel' => 'reviewPrice',
                        'wifiName' => 'review_wifi_speed', 'priceName' => 'review_price_from',
                        'disabled' => 'isOwner || reviewRating === 0',
                    ])
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">Ceritakan pengalaman Anda (opsional, 4 karakter sampai 200 kata)</span>
                        <textarea name="review_body" x-model="reviewBody" :disabled="isOwner || reviewRating === 0" rows="4" maxlength="3000" class="rounded-xl border border-line/70 px-3 py-2" placeholder="Suasananya, makanannya, tempat parkirnya…"></textarea>
                        <span class="text-xs" :class="reviewBodyProblem() ? 'text-red-600' : 'text-ink-muted'" x-text="reviewWords() + ' / 200 kata'"></span>
                    </label>
                </div>
            </section>

            <section class="rounded-2xl border border-line/40 bg-white p-5" x-data="{ owner: false }">
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input type="hidden" name="is_owner" value="0">
                    <input type="checkbox" name="is_owner" value="1" x-model="owner" @change="isOwner = owner" class="size-4 rounded"> Saya pemilik tempat ini
                </label>
                <div x-show="owner" x-cloak class="mt-3">
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">Bukti kepemilikan (NIB atau izin usaha; PDF/JPG/PNG ≤ 5 MB)</span>
                        <input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png" :required="owner" :disabled="!owner">
                    </label>
                    <p class="mt-1 text-xs text-ink-muted">Mencentang saja tidak memberi hak mengelola tempat; klaim tetap diverifikasi Admin. Setelah disetujui, akun Anda menjadi Pemilik Tempat.</p>
                </div>
            </section>

            <p x-show="message" x-cloak class="text-sm" :class="status === 'error' ? 'text-red-700' : 'text-ink-soft'" x-text="message" role="status"></p>

            <div class="flex items-center gap-3">
                <button type="submit" :disabled="sending || blocked" class="rounded-full bg-brand px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-strong disabled:opacity-50">
                    <span x-text="sending ? 'Mengirim…' : 'Kirim usulan'"></span>
                </button>
                <a href="{{ route('home') }}" class="inline-block text-sm hover:underline py-2.5">Batal</a>
            </div>
        </form>
    </div>
@endsection
