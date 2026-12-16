/**
 * Baris yang digeser ke samping (slider, chip kategori, galeri) bisa diseret dengan mouse/touchpad, bukan hanya
 * dengan jari. Sentuhan asli tetap memakai gulir bawaan peramban (lebih halus); di sini hanya pointer mouse.
 * Pasang dengan atribut data-drag-scroll pada elemen ber-overflow-x. Klik setelah menyeret tidak membuka tautan.
 */
const THRESHOLD_PX = 6;

function attach(el) {
    if (el.dataset.dragScrollReady) { return; }
    el.dataset.dragScrollReady = '1';

    let startX = 0;
    let startLeft = 0;
    let active = false;
    let moved = false;

    const stop = () => {
        if (!active) { return; }
        active = false;
        el.style.scrollSnapType = '';
        el.style.scrollBehavior = '';
        el.classList.remove('cursor-grabbing', 'select-none');
        // Tunda reset agar event click yang menyusul pointerup masih bisa dibatalkan.
        setTimeout(() => { moved = false; }, 0);
    };

    el.addEventListener('pointerdown', (e) => {
        if (e.pointerType !== 'mouse' || e.button !== 0 || el.scrollWidth <= el.clientWidth) { return; }
        active = true;
        moved = false;
        startX = e.clientX;
        startLeft = el.scrollLeft;
    });

    el.addEventListener('pointermove', (e) => {
        if (!active) { return; }
        const dx = e.clientX - startX;
        if (!moved && Math.abs(dx) < THRESHOLD_PX) { return; }
        if (!moved) {
            moved = true;
            // Snap dan smooth dimatikan selama diseret supaya isi mengikuti kursor 1:1; dipulihkan saat dilepas.
            el.style.scrollSnapType = 'none';
            el.style.scrollBehavior = 'auto';
            el.classList.add('cursor-grabbing', 'select-none');
        }
        el.scrollLeft = startLeft - dx;
    });

    window.addEventListener('pointerup', stop);
    window.addEventListener('pointercancel', stop);
    el.addEventListener('dragstart', (e) => e.preventDefault());
    el.addEventListener('click', (e) => {
        if (moved) { e.preventDefault(); e.stopPropagation(); }
    }, true);
}

/** Pasang pada semua [data-drag-scroll] di root (default: dokumen); aman dipanggil berulang. */
export function initDragScroll(root = document) {
    root.querySelectorAll('[data-drag-scroll]').forEach(attach);
}

export { attach as attachDragScroll };
