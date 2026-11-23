{{-- FC-10A · laporkan info tempat --}}
<div x-show="reportOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-4 sm:items-center" @keydown.escape.window="reportOpen = false" role="dialog" aria-modal="true" aria-labelledby="report-title">
    <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl" @click.outside="reportOpen = false">
        <h2 id="report-title" class="text-lg font-semibold">Laporkan info tempat</h2>
        @guest
            <p class="mt-2 text-sm text-stone-600">Melapor memerlukan akun agar laporan dapat dipertanggungjawabkan.</p>
            <a href="{{ route('login', ['next' => '/tempat/'.$place->slug]) }}" class="mt-4 inline-block rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white">Masuk atau daftar</a>
        @else
            @if ($isOwner)
                <p class="mt-2 text-sm text-stone-600">Anda pemilik terverifikasi tempat ini; ubah informasinya langsung lewat <a class="underline" href="{{ route('owner.places.edit', $place) }}">editor tempat</a>.</p>
            @elseif ($hasOpenReport)
                <p class="mt-2 text-sm text-stone-600">Laporan Anda untuk tempat ini masih ditinjau Admin. Terima kasih.</p>
            @else
                <form method="POST" action="{{ route('place-reports.store', $place) }}" class="mt-3 flex flex-col gap-3" x-data="{ kind: '' }">
                    @csrf
                    <fieldset class="flex flex-col gap-2 text-sm">
                        <legend class="sr-only">Jenis laporan</legend>
                        @foreach (['CLOSED' => 'Tempat sudah tutup permanen', 'WRONG_INFO' => 'Info salah (jam buka, alamat, lokasi, harga, fasilitas)', 'DUPLICATE' => 'Tempat ini duplikat', 'OTHER' => 'Lainnya'] as $value => $label)
                            <label class="flex items-start gap-2"><input type="radio" name="kind" value="{{ $value }}" x-model="kind" required class="mt-0.5 size-4"> <span>{{ $label }}</span></label>
                        @endforeach
                    </fieldset>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">Catatan <span x-show="['WRONG_INFO','OTHER'].includes(kind)" x-cloak class="text-red-600">(wajib)</span></span>
                        <textarea name="note" rows="3" maxlength="500" :required="['WRONG_INFO','OTHER'].includes(kind)" class="rounded-lg border border-stone-300 px-3 py-2" placeholder="Jelaskan informasi yang benar, bila tahu."></textarea>
                    </label>
                    <div class="flex justify-end gap-2">
                        <button type="button" @click="reportOpen = false" class="rounded-lg px-4 py-2 text-sm hover:bg-stone-100">Batal</button>
                        <button class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white">Kirim laporan</button>
                    </div>
                </form>
            @endif
        @endguest
    </div>
</div>

{{-- FC-7A · laporkan review --}}
<div x-show="reviewReport.open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-4 sm:items-center" @keydown.escape.window="reviewReport.open = false" role="dialog" aria-modal="true" aria-labelledby="report-review-title">
    <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl" @click.outside="reviewReport.open = false">
        <h2 id="report-review-title" class="text-lg font-semibold">Laporkan review</h2>
        @guest
            <p class="mt-2 text-sm text-stone-600">Melapor memerlukan akun.</p>
            <a href="{{ route('login', ['next' => '/tempat/'.$place->slug]) }}" class="mt-4 inline-block rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white">Masuk atau daftar</a>
        @else
            <form method="POST" :action="reviewReport.action" class="mt-3 flex flex-col gap-3" x-data="{ reason: '' }">
                @csrf
                <fieldset class="flex flex-col gap-2 text-sm">
                    <legend class="sr-only">Alasan</legend>
                    @foreach (['SPAM' => 'Spam atau promosi', 'SARA' => 'Ujaran SARA atau kebencian', 'FAKE' => 'Review palsu', 'OTHER' => 'Lainnya'] as $value => $label)
                        <label class="flex items-start gap-2"><input type="radio" name="reason" value="{{ $value }}" x-model="reason" required class="mt-0.5 size-4"> <span>{{ $label }}</span></label>
                    @endforeach
                </fieldset>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Catatan <span x-show="reason === 'OTHER'" x-cloak class="text-red-600">(wajib)</span></span>
                    <textarea name="note" rows="3" maxlength="500" :required="reason === 'OTHER'" class="rounded-lg border border-stone-300 px-3 py-2"></textarea>
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="reviewReport.open = false" class="rounded-lg px-4 py-2 text-sm hover:bg-stone-100">Batal</button>
                    <button class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white">Kirim laporan</button>
                </div>
            </form>
        @endguest
    </div>
</div>

{{-- FC-8 · klaim kepemilikan --}}
<div x-show="claimOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-black/50 p-4 sm:items-center" @keydown.escape.window="claimOpen = false" role="dialog" aria-modal="true" aria-labelledby="claim-title">
    <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl" @click.outside="claimOpen = false">
        <h2 id="claim-title" class="text-lg font-semibold">Klaim sebagai pemilik</h2>
        @guest
            <p class="mt-2 text-sm text-stone-600">Masuk dulu untuk mengajukan klaim.</p>
            <a href="{{ route('login', ['next' => '/tempat/'.$place->slug]) }}" class="mt-4 inline-block rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white">Masuk atau daftar</a>
        @else
            <p class="mt-2 text-sm text-stone-600">Lampirkan bukti kepemilikan (mis. izin usaha, NIB, atau foto papan nama; PDF/JPG/PNG ≤ 5 MB). Klaim diverifikasi Admin; setelah disetujui akun Anda menjadi Pemilik Tempat. Bukti disimpan privat dan dihapus bila akun Anda dihapus.</p>
            <form method="POST" action="{{ route('owner.places.claim', $place) }}" enctype="multipart/form-data" class="mt-3 flex flex-col gap-3">
                @csrf
                <input type="file" name="evidence" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required class="text-sm">
                <div class="flex justify-end gap-2">
                    <button type="button" @click="claimOpen = false" class="rounded-lg px-4 py-2 text-sm hover:bg-stone-100">Batal</button>
                    <button class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white">Ajukan klaim</button>
                </div>
            </form>
        @endguest
    </div>
</div>
