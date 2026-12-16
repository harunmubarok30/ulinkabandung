{{-- Satu jendela laporan untuk seluruh halaman (resources/js/kabar.js · reportDialog). HP: lembar dari bawah; desktop: dialog. --}}
<div x-data="reportDialog()" @open-report.window="show($event.detail)" @keydown.escape.window="open = false">
    <div x-show="open" x-cloak class="fixed inset-0 z-[1100] flex items-end justify-center bg-ink/50 backdrop-blur-sm sm:items-center sm:p-6"
        x-transition:enter="transition-opacity duration-200" x-transition:enter-start="opacity-0" x-transition:leave="transition-opacity duration-150" x-transition:leave-end="opacity-0"
        @click.self="open = false">
        <form x-ref="dialog" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="lapor-judul" @submit.prevent="send()"
            x-show="open" x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-6 opacity-0 sm:translate-y-2"
            class="flex max-h-[90dvh] w-full flex-col gap-4 overflow-y-auto rounded-t-3xl bg-white p-5 pb-[calc(1.25rem+env(safe-area-inset-bottom))] shadow-2xl outline-none sm:max-w-md sm:rounded-3xl sm:pb-5">
            <div class="mx-auto h-1 w-10 rounded-full bg-line/70 sm:hidden" aria-hidden="true"></div>
            <div>
                <h2 id="lapor-judul" class="text-lg font-bold">Laporkan <span x-text="label"></span></h2>
                <p x-show="!owner" class="mt-1 text-sm text-ink-soft">Laporan dirahasiakan dan ditinjau Admin. Penulis tidak tahu siapa yang melapor.</p>
                <p x-show="owner" x-cloak class="mt-2 rounded-xl bg-amber-50 p-3 text-xs leading-relaxed text-brand-container ring-1 ring-inset ring-amber-200">
                    <span class="font-bold">Laporan Pemilik Tempat.</span> Postingan tetap tayang sampai Admin menyetujui take down. Status laporan bisa dipantau di menu <span class="font-semibold">Tempat saya</span>.
                </p>
            </div>
            <fieldset class="flex flex-col gap-2">
                <legend class="sr-only">Alasan</legend>
                @foreach (\App\Models\PostReport::REASONS as $value => $text)
                    <label class="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl border px-3.5 text-sm font-medium transition-colors"
                        :class="reason === @js($value) ? 'border-brand bg-brand-soft/60 text-ink' : 'border-line/60 hover:bg-surface-low'">
                        <input type="radio" name="reason" value="{{ $value }}" x-model="reason" class="size-4 accent-[var(--color-brand)]">
                        {{ $text }}
                    </label>
                @endforeach
            </fieldset>
            <label class="flex flex-col gap-1 text-sm">
                <span class="font-semibold">Catatan <span class="font-normal text-ink-muted" x-text="owner ? '(wajib, min. 10 karakter)' : (reason === 'OTHER' ? '(wajib)' : '(opsional)')"></span></span>
                <textarea x-model="note" rows="3" maxlength="300" class="rounded-xl border border-line/70 px-3 py-2 text-base focus:border-brand-container focus:outline-none focus:ring-2 focus:ring-brand-container/20 sm:text-sm" placeholder="Jelaskan singkat apa yang salah"></textarea>
            </label>
            <div class="flex gap-2">
                <button type="button" @click="open = false" class="min-h-11 flex-1 rounded-xl border border-line/70 text-sm font-semibold hover:bg-surface-low">Batal</button>
                <button type="submit" :disabled="sending" class="min-h-11 flex-1 rounded-xl bg-red-700 text-sm font-bold text-white transition-colors hover:bg-red-800 disabled:opacity-60">
                    <span x-text="sending ? 'Mengirim…' : 'Kirim laporan'">Kirim laporan</span>
                </button>
            </div>
        </form>
    </div>
</div>
