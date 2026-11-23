/**
 * Penanda loading saat berpindah halaman. Muncul setelah jeda singkat supaya perpindahan yang cepat tidak berkedip,
 * dan disembunyikan lagi saat halaman tampil dari cache peramban (tombol Kembali).
 */
const SHOW_DELAY_MS = 150;
const SAFETY_HIDE_MS = 20000;

let showTimer = null;
let safetyTimer = null;

function loader() {
    return document.getElementById('page-loader');
}

export function showLoader() {
    const el = loader();
    if (!el || showTimer !== null) {
        return;
    }
    showTimer = setTimeout(() => {
        el.hidden = false;
        el.setAttribute('aria-hidden', 'false');
    }, SHOW_DELAY_MS);
    // Jaring pengaman: bila navigasi batal (mis. unduhan), penanda tidak menempel selamanya.
    safetyTimer = setTimeout(hideLoader, SAFETY_HIDE_MS);
}

export function hideLoader() {
    clearTimeout(showTimer);
    clearTimeout(safetyTimer);
    showTimer = null;
    safetyTimer = null;
    const el = loader();
    if (el) {
        el.hidden = true;
        el.setAttribute('aria-hidden', 'true');
    }
}

function isPlainInternalLink(a, event) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return false;
    }
    if (a.target && a.target !== '_self') {
        return false;
    }
    if (a.hasAttribute('download') || a.origin !== window.location.origin) {
        return false;
    }
    if (a.protocol !== 'http:' && a.protocol !== 'https:') {
        return false;
    }
    // Lompatan dalam halaman yang sama (#peta) tidak memuat ulang apa pun.
    return !(a.pathname === window.location.pathname && a.search === window.location.search && a.hash !== '');
}

export function initLoader() {
    document.addEventListener('click', (event) => {
        const a = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (a && isPlainInternalLink(a, event)) {
            showLoader();
        }
    });

    // Formulir biasa. Formulir yang dikirim lewat fetch (Alpine @submit.prevent) sudah defaultPrevented.
    document.addEventListener('submit', (event) => {
        if (!event.defaultPrevented && event.target instanceof HTMLFormElement && (event.target.target === '' || event.target.target === '_self')) {
            showLoader();
        }
    });

    window.addEventListener('pageshow', hideLoader);
}
