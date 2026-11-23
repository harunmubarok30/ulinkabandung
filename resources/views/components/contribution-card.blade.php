@props(['summary', 'bonus' => null])
{{-- Kartu reputasi kontribusi (poin, level, progres, lencana). $bonus = poin yang akan didapat bila usulan ini disetujui. --}}
<section {{ $attributes->class(['rounded-2xl bg-white p-6 shadow-sm']) }} aria-labelledby="judul-reputasi">
    <div class="mb-4 flex items-center justify-between gap-2">
        <h2 id="judul-reputasi" class="text-[10px] font-semibold uppercase tracking-wider text-ink-muted">Reputasi warga</h2>
        <span class="inline-flex items-center gap-1 rounded-full bg-brand-soft px-2.5 py-0.5 text-[11px] font-bold text-brand-container">★ Lv. {{ $summary['level']['number'] }} {{ $summary['level']['name'] }}</span>
    </div>

    <div class="mb-5 flex items-center gap-4 rounded-xl bg-gradient-to-r from-brand-soft/70 to-surface-low p-4">
        <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-amber-600 text-white shadow-sm" aria-hidden="true">
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="9" r="5"/><path d="m8.5 13.5-1.5 7 5-2.5 5 2.5-1.5-7"/></svg>
        </span>
        <div>
            <div class="text-[10px] font-bold uppercase tracking-wide text-brand">{{ $bonus ? 'Bila usulan ini disetujui' : 'Total poin kontribusi' }}</div>
            <div class="font-heading text-xl font-extrabold">{{ $bonus ? '+'.$bonus.' poin' : number_format($summary['points'], 0, ',', '.').' poin' }}</div>
        </div>
    </div>

    <div class="mb-4 flex flex-col gap-2">
        @if ($summary['next'])
            <div class="flex items-center justify-between text-xs">
                <span class="font-semibold">Progres ke {{ $summary['next']['name'] }} (Lv. {{ $summary['level']['number'] + 1 }})</span>
                <span class="font-bold text-brand">{{ $summary['points'] }} / {{ $summary['next']['at'] }} poin</span>
            </div>
        @else
            <div class="text-xs font-semibold">Level tertinggi tercapai: {{ $summary['level']['name'] }}</div>
        @endif
        <div class="h-3 w-full overflow-hidden rounded-full bg-surface-container p-0.5" role="progressbar" aria-valuenow="{{ $summary['progress'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progres level">
            <div class="h-full rounded-full bg-gradient-to-r from-amber-600 to-brand" style="width: {{ max(3, $summary['progress']) }}%"></div>
        </div>
        <p class="text-[11px] text-ink-soft">{{ $summary['approved'] }} usulan disetujui &middot; {{ $summary['reviews'] }} review tayang</p>
    </div>

    @if ($summary['badges'] !== [])
        <div class="mb-3 flex flex-wrap gap-2">
            @foreach ($summary['badges'] as $badge)
                <span class="inline-flex items-center gap-1 rounded-full bg-open-soft px-2.5 py-1 text-[11px] font-semibold text-open">🏅 {{ $badge['name'] }}</span>
            @endforeach
        </div>
    @endif
    @if ($summary['nextBadge'])
        <p class="flex items-start gap-2.5 rounded-lg bg-surface-low p-3 text-xs text-ink-soft">
            <span aria-hidden="true">🎯</span>
            <span>Tinggal <strong>{{ $summary['nextBadge']['left'] }} {{ $summary['nextBadge']['unit'] }}</strong> lagi untuk lencana <strong>{{ $summary['nextBadge']['name'] }}</strong>.</span>
        </p>
    @endif
</section>
