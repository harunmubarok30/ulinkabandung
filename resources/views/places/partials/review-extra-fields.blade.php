{{--
    Isian review tambahan (opsional): koneksi Wi-Fi dan harga mulai dari. Dipakai formulir review di halaman tempat
    dan bagian review di formulir usulan tempat.
    $wifiModel / $priceModel : nama properti Alpine yang menampung pilihan.
    $wifiName / $priceName   : bila diisi, ikut terkirim sebagai input formulir biasa (formulir usulan).
    $disabled                : ekspresi Alpine yang menonaktifkan isian (mis. belum memilih rating).
--}}
@php
    $wifiName ??= null;
    $priceName ??= null;
    $disabled ??= 'false';
@endphp
<fieldset>
    <legend class="mb-1 text-sm font-medium">Koneksi Wi-Fi (opsional)</legend>
    <p class="mb-2 text-xs text-stone-500">Bagaimana Wi-Fi saat Anda berkunjung? Ketuk lagi untuk membatalkan.</p>
    @if ($wifiName)
        <input type="hidden" name="{{ $wifiName }}" :value="{{ $wifiModel }} ?? ''" :disabled="{{ $disabled }}">
    @endif
    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3" role="group" aria-label="Koneksi Wi-Fi">
        @foreach (\App\Enums\WifiSpeed::cases() as $speed)
            @php($tone = ['FAST' => 'border-emerald-400 bg-emerald-50 text-emerald-900', 'GOOD' => 'border-amber-400 bg-amber-50 text-amber-900', 'SLOW' => 'border-rose-400 bg-rose-50 text-rose-900'][$speed->value])
            <button type="button" :disabled="{{ $disabled }}"
                @click="{{ $wifiModel }} = ({{ $wifiModel }} === '{{ $speed->value }}' ? null : '{{ $speed->value }}')"
                :aria-pressed="{{ $wifiModel }} === '{{ $speed->value }}'"
                class="flex min-h-12 items-center gap-2 rounded-lg border px-3 py-2 text-left text-sm transition disabled:cursor-not-allowed disabled:opacity-50"
                :class="{{ $wifiModel }} === '{{ $speed->value }}' ? '{{ $tone }} font-semibold ring-1 ring-current' : 'border-stone-300 bg-white hover:bg-stone-50'">
                <x-wifi-icon :bars="$speed->bars()" class="size-5" />
                <span class="flex flex-col leading-tight">
                    <span>{{ $speed->label() }}</span>
                    <span class="text-[11px] font-normal opacity-80">{{ $speed->hint() }}</span>
                </span>
            </button>
        @endforeach
    </div>
</fieldset>

<label class="flex flex-col gap-1 text-sm">
    <span class="font-medium">Harga mulai dari (opsional)</span>
    <span class="text-xs text-stone-500">Perkiraan pengeluaran paling murah per orang, mis. secangkir kopi atau seporsi makanan.</span>
    <span class="flex max-w-xs items-center overflow-hidden rounded-lg border border-stone-300 bg-white focus-within:ring-2 focus-within:ring-amber-500">
        <span class="flex items-center gap-1 border-r border-stone-200 bg-stone-50 px-3 py-2 text-stone-600">
            <svg class="size-4 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
            Rp
        </span>
        <input type="text" inputmode="numeric" autocomplete="off" maxlength="12" placeholder="25.000" aria-label="Harga mulai dari dalam rupiah"
            @if ($priceName) name="{{ $priceName }}" @endif
            :disabled="{{ $disabled }}"
            x-model="{{ $priceModel }}"
            @input="{{ $priceModel }} = $event.target.value.replace(/\D/g, '').replace(/^0+/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.')"
            class="w-full min-w-0 border-0 px-3 py-2 focus:outline-none disabled:bg-stone-50">
    </span>
</label>
