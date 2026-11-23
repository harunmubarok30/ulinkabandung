@extends('layouts.app')

@section('title', $title)

@section('content')
    @php
        $days = \App\Models\Place::dayNames();
        $statusLabel = ['AVAILABLE' => 'Tersedia', 'UNAVAILABLE' => 'Tidak tersedia', 'UNKNOWN' => 'Belum diketahui'];
        $accessLabel = ['AVAILABLE' => 'Ya', 'UNAVAILABLE' => 'Tidak', 'UNKNOWN' => 'Belum diketahui'];
        $duplicateCheck = ! empty($adminCreate);
    @endphp
    <div class="mx-auto flex max-w-3xl flex-col gap-5">
        <a href="{{ $backUrl }}" class="inline-block text-sm text-ink-muted hover:underline pointer-coarse:py-3">&larr; Kembali</a>
        <div>
            <h1 class="text-2xl font-bold">{{ $title }}</h1>
            @if ($report)
                <p class="mt-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                    Laporan dari pengguna: <strong>{{ $report->kind->value }}</strong>@if ($report->note) &mdash; &ldquo;{{ $report->note }}&rdquo;@endif.
                    Laporan akan selesai otomatis saat perubahan disimpan.
                </p>
            @endif
        </div>

        @isset($adminStatusUrl)
            <form method="POST" action="{{ $adminStatusUrl }}" class="flex flex-wrap items-center gap-3 rounded-2xl border border-line/40 bg-white p-4">
                @csrf
                <span class="text-sm">Status saat ini: <strong>{{ $adminStatus->value }}</strong></span>
                @php
                    $next = ['DRAFT' => ['ACTIVE' => 'Aktifkan'], 'ACTIVE' => ['CLOSED' => 'Tandai tutup'], 'CLOSED' => ['ACTIVE' => 'Buka kembali']][$adminStatus->value];
                @endphp
                @foreach ($next as $value => $label)
                    <button name="status" value="{{ $value }}" class="rounded-xl border border-line/70 px-3 py-1.5 text-sm font-semibold hover:bg-surface-low">{{ $label }}</button>
                @endforeach
                @if ($adminStatus->value === 'ACTIVE')
                    <a href="{{ route('places.show', $place) }}" class="ml-auto text-sm text-brand underline pointer-coarse:py-3">Lihat halaman publik</a>
                @endif
            </form>
        @endisset

        @if ($place && auth()->user()->can('managePhotos', $place))
            @include('places.partials.place-photos-editor')
        @endif

        <form method="POST" action="{{ $action }}" class="flex flex-col gap-5"
            x-data="placeEditor({
                lat: {{ $lat }}, lng: {{ $lng }}, name: @js(old('name', $place->name ?? '')),
                menu: @js(old('menu', $menu)), hours: @js(old('opening_hours', $hours)),
                checkUrl: @js(route('submissions.duplicates')), placeId: {{ $place->id ?? 'null' }},
            })">
            @csrf
            @if ($method !== 'POST') @method($method) @endif
            <input type="hidden" name="lat" :value="lat">
            <input type="hidden" name="lng" :value="lng">

            {{-- info dasar & lokasi --}}
            <section class="rounded-2xl border border-line/40 bg-white p-5">
                <h2 class="mb-3 text-lg font-bold">Info dasar</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                        <span class="font-medium">Nama tempat</span>
                        <input type="text" name="name" x-model="name" @input="check()" required minlength="3" maxlength="150" class="rounded-xl border border-line/70 px-3 py-2">
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">Kategori</span>
                        <select name="category_id" required class="rounded-xl border border-line/70 px-3 py-2">
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}" @selected((int) old('category_id', $place->category_id ?? 0) === $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">Alamat</span>
                        <input type="text" name="address" value="{{ old('address', $place->address ?? '') }}" maxlength="255" class="rounded-xl border border-line/70 px-3 py-2">
                    </label>
                </div>

                <div class="mt-4">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-medium">Lokasi: geser pin atau ketuk peta</p>
                        <button type="button" @click="locate()" class="rounded-xl border border-line/70 px-3 py-1 text-sm hover:bg-surface-low">Gunakan lokasi saya</button>
                    </div>
                    <div id="pin-map" data-lat="{{ $lat }}" data-lng="{{ $lng }}" class="z-0 h-64 w-full overflow-hidden rounded-xl border border-line/40"></div>
                    <p class="mt-2 text-sm" x-cloak>
                        <span x-show="inCity && zone === 'inside'" class="text-emerald-700">Kecamatan: <strong x-text="district ?? '…'"></strong></span>
                        <span x-show="inCity && zone === 'nearby'" class="block rounded-xl bg-amber-50 p-2 text-amber-900">&#9888; <strong>Di luar Kota Bandung.</strong> <span x-text="zoneMessage"></span></span>
                        <span x-show="!inCity" class="block rounded-xl bg-red-50 p-2 text-red-800">&#9940; <span x-text="zoneMessage"></span></span>
                    </p>
                    @if ($duplicateCheck)
                        <div x-show="candidates.length" x-cloak class="mt-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
                            <p class="font-semibold">Mungkin sudah ada tempat serupa di dekat sini:</p>
                            <ul class="mt-1 list-inside list-disc">
                                <template x-for="c in candidates" :key="c.type + c.id">
                                    <li><a :href="c.url ?? '#'" class="underline" x-text="c.name"></a> <span class="text-brand" x-text="'(' + c.distance_m + ' m)'"></span></li>
                                </template>
                            </ul>
                            <p class="mt-1 text-xs">Ini hanya peringatan; Anda tetap boleh menyimpan.</p>
                        </div>
                    @endif
                </div>
            </section>

            {{-- harga & menu: hanya untuk tempat yang sudah ada --}}
            @if ($place)
                <section class="rounded-2xl border border-line/40 bg-white p-5">
                    <h2 class="mb-1 text-lg font-bold">Harga</h2>
                    <p class="mb-3 text-xs text-ink-muted">Isi keduanya, atau kosongkan keduanya. Tanggal pembaruan harga berubah hanya bila angkanya berubah.</p>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="flex flex-col gap-1 text-sm"><span class="font-medium">Harga minimal (Rp)</span>
                            <input type="number" name="min_price" min="0" step="500" value="{{ old('min_price', $place->price->min_price ?? '') }}" class="rounded-xl border border-line/70 px-3 py-2"></label>
                        <label class="flex flex-col gap-1 text-sm"><span class="font-medium">Harga maksimal (Rp)</span>
                            <input type="number" name="max_price" min="0" step="500" value="{{ old('max_price', $place->price->max_price ?? '') }}" class="rounded-xl border border-line/70 px-3 py-2"></label>
                    </div>
                </section>

                <section class="rounded-2xl border border-line/40 bg-white p-5">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 class="text-lg font-bold">Menu</h2>
                        <button type="button" @click="addMenu()" class="rounded-xl border border-line/70 px-3 py-1 text-sm hover:bg-surface-low">+ Tambah menu</button>
                    </div>
                    <p x-show="!menu.length" class="text-sm text-ink-muted">Belum ada menu.</p>
                    <div class="flex flex-col gap-2">
                        <template x-for="(m, i) in menu" :key="i">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="text" :name="'menu[' + i + '][name]'" x-model="m.name" maxlength="100" placeholder="Nama menu" class="min-w-0 grow rounded-xl border border-line/70 px-3 py-2 text-sm">
                                <input type="number" :name="'menu[' + i + '][price]'" x-model="m.price" min="0" step="500" placeholder="Harga" class="w-28 rounded-xl border border-line/70 px-3 py-2 text-sm">
                                <label class="flex items-center gap-1 text-xs"><input type="hidden" :name="'menu[' + i + '][is_signature]'" value="0"><input type="checkbox" :name="'menu[' + i + '][is_signature]'" value="1" x-model="m.is_signature" class="size-4"> Andalan</label>
                                <button type="button" @click="removeMenu(i)" class="text-sm text-red-600" aria-label="Hapus menu">Hapus</button>
                            </div>
                        </template>
                    </div>
                </section>
            @endif

            {{-- jam buka --}}
            <section class="rounded-2xl border border-line/40 bg-white p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-lg font-bold">Jam buka (WIB)</h2>
                    <button type="button" @click="addHour()" class="rounded-xl border border-line/70 px-3 py-1 text-sm hover:bg-surface-low">+ Tambah rentang</button>
                </div>
                <p class="mb-2 text-xs text-ink-muted">Satu hari boleh punya lebih dari satu rentang. Jam tutup lebih awal dari jam buka berarti melewati tengah malam.</p>
                <p x-show="!hours.length" class="text-sm text-ink-muted">Belum ada jam buka.</p>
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
                            <template x-if="!h.all">
                                <span class="flex items-center gap-1 text-sm">
                                    <input type="time" x-model="h.opens_at" required class="rounded-xl border border-line/70 px-2 py-1.5">
                                    –
                                    <input type="time" x-model="h.closes_at" required class="rounded-xl border border-line/70 px-2 py-1.5">
                                </span>
                            </template>
                            <span x-show="h.all" class="text-sm text-ink-soft">24 jam</span>
                            <label class="flex items-center gap-1 text-xs"><input type="checkbox" x-model="h.all" class="size-4"> 24 jam</label>
                            <button type="button" @click="removeHour(i)" class="text-sm text-red-600">Hapus</button>
                        </div>
                    </template>
                </div>
            </section>

            {{-- fasilitas & info akses --}}
            <section class="rounded-2xl border border-line/40 bg-white p-5">
                <h2 class="mb-3 text-lg font-bold">Fasilitas &amp; info akses</h2>
                @foreach (['UMUM' => 'Fasilitas umum', 'AKSES' => 'Info akses Bandung'] as $group => $heading)
                    <h3 class="mb-2 mt-3 text-sm font-semibold text-ink-soft first:mt-0">{{ $heading }}</h3>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($facilityGroups[$group] ?? [] as $f)
                            @php($current = old('facilities.'.$f->code, $statuses[$f->code] ?? 'UNKNOWN'))
                            <label class="flex items-center justify-between gap-3 text-sm">
                                <span>{{ $f->name }}</span>
                                <select name="facilities[{{ $f->code }}]" class="rounded-xl border border-line/70 px-2 py-1.5 text-sm">
                                    @foreach (($group === 'AKSES' ? $accessLabel : $statusLabel) as $value => $label)
                                        <option value="{{ $value }}" @selected($current === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                    </div>
                @endforeach
            </section>

            <div class="flex items-center gap-3">
                <button type="submit" :disabled="!inCity" class="rounded-full bg-brand px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-strong disabled:opacity-50">{{ $submitLabel }}</button>
                <a href="{{ $backUrl }}" class="inline-block text-sm hover:underline pointer-coarse:py-3">Batal</a>
            </div>
        </form>
    </div>
@endsection
