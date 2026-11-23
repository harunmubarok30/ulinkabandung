{{-- Animasi loading sederhana saat pindah halaman atau mengirim formulir; dikendalikan resources/js/loader.js. --}}
<div id="page-loader" class="page-loader" hidden aria-hidden="true">
    <div class="page-loader__bar"></div>
    <div class="page-loader__veil">
        <div class="page-loader__box" role="status">
            <svg class="size-9 animate-spin text-amber-600" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".2" stroke-width="3"/>
                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
            </svg>
            <span class="text-sm font-medium text-stone-700">Memuat…</span>
        </div>
    </div>
</div>
