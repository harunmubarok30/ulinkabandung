@props(['amount', 'estimated' => false, 'votes' => 0, 'prefix' => 'Mulai'])
{{-- Harga mulai dari. "±" = perkiraan dari isian pengunjung (median), bukan harga resmi pemilik/admin. --}}
@if ($amount)
    <span {{ $attributes->class(['inline-flex items-center gap-1 rounded-full bg-surface-container px-2 py-0.5 text-xs font-semibold text-ink-soft ring-1 ring-inset ring-line/40']) }}
        title="{{ $estimated ? 'Perkiraan harga mulai dari'.($votes ? ' menurut '.$votes.' pengunjung' : '') : 'Harga mulai dari (per orang)' }}">
        <svg class="size-3.5 shrink-0 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="2" y="6" width="20" height="12" rx="2" />
            <circle cx="12" cy="12" r="2.5" />
            <path d="M6 12h.01M18 12h.01" />
        </svg>
        {{ $prefix }} {{ $estimated ? '±' : '' }}{{ \App\Models\Place::formatRupiah((int) $amount) }}
    </span>
@endif
