import { attachDragScroll } from './drag-scroll';
/**
 * Jendela detail tempat saat titik peta diketuk (beranda dan halaman cari). Data diambil dari route map.place saat
 * dibuka saja, supaya titik peta tetap ringan. Memakai <dialog> bawaan: Esc menutup, fokus terkunci di dalam,
 * latar diredupkan. Di HP tampil sebagai lembar dari bawah; di layar lebar di tengah dengan foto di kiri.
 */

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/** Membuat elemen; teks selalu lewat textContent agar HTML dari nama/alamat tempat tidak pernah dieksekusi. */
export const node = (tag, className, text) => {
    const n = document.createElement(tag);
    if (className) { n.className = className; }
    if (text !== undefined && text !== null) { n.textContent = text; }

    return n;
};

export const formatNumber = (n) => n.toLocaleString('id-ID');

/** Sama dengan App\Enums\WifiSpeed: label, jumlah garis sinyal, dan warna lencana. */
export const WIFI = {
    FAST: { label: 'Ngebut', bars: 3, tone: 'bg-emerald-50 text-emerald-800 ring-emerald-200' },
    GOOD: { label: 'Cukup', bars: 2, tone: 'bg-amber-50 text-brand ring-amber-200' },
    SLOW: { label: 'Lemot', bars: 1, tone: 'bg-rose-50 text-rose-800 ring-rose-200' },
};

const SVG = 'http://www.w3.org/2000/svg';
const svgIcon = (paths, extra = {}) => {
    const svg = document.createElementNS(SVG, 'svg');
    for (const [k, v] of Object.entries({ viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2.25', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true', class: 'size-3.5 shrink-0', ...extra })) {
        svg.setAttribute(k, v);
    }
    for (const p of paths) {
        const el = document.createElementNS(SVG, p.tag ?? 'path');
        for (const [k, v] of Object.entries(p)) { if (k !== 'tag') { el.setAttribute(k, v); } }
        svg.append(el);
    }

    return svg;
};

/** Ikon Wi-Fi bergaris: garis yang menyala = kekuatan koneksi (3 ngebut, 2 cukup, 1 lemot). */
export const wifiIcon = (bars) => svgIcon([
    { d: 'M2 8.82a15 15 0 0 1 20 0', ...(bars < 3 ? { opacity: '0.25' } : {}) },
    { d: 'M5 12.86a10 10 0 0 1 14 0', ...(bars < 2 ? { opacity: '0.25' } : {}) },
    { d: 'M8.5 16.43a5 5 0 0 1 7 0' },
    { d: 'M12 20h.01', 'stroke-width': '3' },
]);

const moneyIcon = () => svgIcon([
    { tag: 'rect', x: '2', y: '6', width: '20', height: '12', rx: '2' },
    { tag: 'circle', cx: '12', cy: '12', r: '2.5' },
    { d: 'M6 12h.01M18 12h.01' },
], { 'stroke-width': '2', class: 'size-3.5 shrink-0 text-emerald-700' });

/** Lencana "Wi-Fi ngebut/cukup/lemot"; null bila belum ada penilaian. */
export function wifiBadge(value, votes = 0) {
    const w = WIFI[value];
    if (!w) { return null; }
    const badge = node('span', `inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset ${w.tone}`);
    badge.append(wifiIcon(w.bars), document.createTextNode(`Wi-Fi ${w.label.toLowerCase()}`));
    if (votes > 0) { badge.append(node('span', 'font-normal opacity-75', `(${votes})`)); }

    return badge;
}

/** Lencana "Mulai Rp25.000" ("±" = perkiraan dari pengunjung); null bila belum ada data harga. */
export function priceBadge(amount, estimated = false) {
    if (!amount) { return null; }
    const badge = node('span', 'inline-flex items-center gap-1 rounded-full bg-surface-container px-2 py-0.5 text-xs font-semibold text-ink-soft ring-1 ring-inset ring-line/40');
    badge.title = estimated ? 'Perkiraan harga mulai dari menurut pengunjung' : 'Harga mulai dari (per orang)';
    badge.append(moneyIcon(), document.createTextNode(`Mulai ${estimated ? '±' : ''}Rp${formatNumber(amount)}`));

    return badge;
}

/** Baris rating: ★★★★☆ 4,5 (12 review), atau "Belum ada review". */
export function ratingLine(rating, reviews, { dark = false } = {}) {
    const line = node('div', 'flex flex-wrap items-center gap-x-1.5 text-xs');
    if (!(reviews > 0) || rating === null || rating === undefined) {
        line.append(node('span', dark ? 'text-white/85' : 'text-ink-muted', 'Belum ada review'));

        return line;
    }

    const score = rating.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    const filled = Math.round(rating);
    const stars = node('span', 'text-sm leading-none tracking-tight');
    stars.setAttribute('aria-hidden', 'true');
    stars.append(node('span', 'text-amber-400', '★'.repeat(filled)), node('span', dark ? 'text-white/35' : 'text-stone-300', '★'.repeat(5 - filled)));
    line.append(
        stars,
        node('span', dark ? 'font-semibold text-white' : 'font-semibold text-ink', score),
        node('span', dark ? 'text-white/85' : 'text-ink-muted', `(${formatNumber(reviews)} review)`),
    );

    return line;
}

let dialogEl = null;
let body = null;
let request = null;

function dialog() {
    if (dialogEl) { return dialogEl; }

    dialogEl = node('dialog', 'place-detail m-0 mt-auto max-h-[92dvh] w-full max-w-full overflow-hidden rounded-t-2xl bg-white p-0 text-ink shadow-2xl backdrop:bg-stone-950/55 sm:m-auto sm:max-h-[min(40rem,90vh)] sm:w-[min(52rem,calc(100vw-2rem))] sm:rounded-2xl');
    dialogEl.setAttribute('aria-labelledby', 'place-detail-title');

    // Tombol tutup di luar area gulir supaya selalu terlihat.
    const close = node('button', 'absolute right-3 top-3 z-10 inline-flex size-10 items-center justify-center rounded-full bg-white/95 text-lg text-ink-soft shadow-md hover:bg-white', '✕');
    close.type = 'button';
    close.setAttribute('aria-label', 'Tutup');
    close.addEventListener('click', () => dialogEl.close());

    body = node('div', 'relative grid max-h-[92dvh] overflow-y-auto sm:max-h-[min(40rem,90vh)] sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] sm:overflow-hidden');
    dialogEl.append(close, body);

    // Ketuk area gelap di luar jendela untuk menutup.
    dialogEl.addEventListener('click', (e) => { if (e.target === dialogEl) { dialogEl.close(); } });
    dialogEl.addEventListener('close', () => {
        request?.abort();
        document.documentElement.classList.remove('overflow-hidden');
    });
    document.body.append(dialogEl);

    return dialogEl;
}

function hero(name, photo) {
    const box = node('div', 'relative h-48 overflow-hidden bg-gradient-to-br from-stone-600 to-stone-900 sm:h-auto sm:min-h-[22rem]');
    if (photo) {
        const img = node('img', 'absolute inset-0 size-full object-cover');
        img.src = photo;
        img.alt = `Foto ${name} dari pengunjung`;
        box.append(img);
    } else {
        box.append(node('div', 'absolute inset-0 flex items-center justify-center text-8xl font-black text-white/10 select-none', (name || '?').trim().charAt(0).toUpperCase()));
    }

    return box;
}

function heroCaption(d, { pending = false } = {}) {
    const cap = node('div', 'absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/85 via-black/45 to-transparent p-4 pt-16 text-white');
    const title = node('h2', 'text-xl font-bold leading-tight sm:text-2xl', d.name);
    title.id = 'place-detail-title';
    cap.append(title, pending ? node('div', 'text-xs text-white/85', 'Memuat…') : ratingLine(d.rating, d.reviews, { dark: true }));
    const meta = [d.category, d.district].filter(Boolean).join(' · ');
    if (meta) { cap.append(node('div', 'mt-1 text-xs text-white/85', meta)); }

    return cap;
}

function loading(name) {
    const box = hero(name, null);
    box.append(heroCaption({ name }, { pending: true }));
    const side = node('div', 'flex flex-col gap-3 p-5');
    side.setAttribute('aria-busy', 'true');
    side.append(node('span', 'sr-only', 'Memuat detail tempat…'));
    for (const w of ['w-full h-10', 'w-3/4 h-4', 'w-2/3 h-4', 'w-1/2 h-4', 'w-full h-11']) {
        side.append(node('div', `animate-pulse rounded-xl bg-stone-200 ${w}`));
    }
    body.replaceChildren(box, side);
}

function failed(name, fallbackUrl) {
    const side = node('div', 'flex flex-col gap-3 p-5 sm:col-span-2');
    side.append(node('div', 'pr-10 font-semibold', name), node('div', 'text-sm text-ink-soft', 'Detail tempat tidak dapat dimuat. Periksa koneksi lalu coba lagi.'));
    const link = node('a', 'inline-flex min-h-11 items-center justify-center rounded-xl bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-strong', 'Buka halaman tempat');
    link.href = fallbackUrl;
    side.append(link);
    body.replaceChildren(side);
}

function infoRow(label, value) {
    const row = node('div');
    row.append(node('dt', 'text-xs font-semibold uppercase tracking-wide text-ink-muted', label));
    const dd = node('dd', 'mt-0.5 text-sm');
    if (value instanceof Node) { dd.append(value); } else { dd.textContent = value; }
    row.append(dd);

    return row;
}

function chips(label, items, className) {
    const box = node('div');
    box.append(node('div', 'text-xs font-semibold uppercase tracking-wide text-ink-muted', label));
    const list = node('div', 'mt-1.5 flex flex-wrap gap-1.5');
    for (const item of items) { list.append(node('span', `rounded-full px-2.5 py-1 text-xs font-medium ${className}`, item)); }
    box.append(list);

    return box;
}

/** Pesan untuk aksi yang ditolak server (bukan 2xx), supaya tombol tidak pernah gagal diam-diam. */
export function actionError(status, body = {}, fallback = 'Gagal menyimpan. Coba lagi.') {
    if (status === 419) { return 'Sesi Anda kedaluwarsa. Muat ulang halaman lalu coba lagi.'; }
    if (status === 429) { return 'Terlalu sering. Coba lagi sebentar lagi.'; }
    return body?.message || fallback;
}

const actionClass = 'inline-flex min-h-10 items-center justify-center gap-1 rounded-xl border border-line/70 bg-white px-2 text-xs font-semibold text-ink hover:bg-surface-low disabled:opacity-60';

function render(d) {
    const box = hero(d.name, d.photos?.[0]);
    box.append(heroCaption(d));

    const side = node('div', 'flex flex-col gap-4 p-5 sm:overflow-y-auto');

    // Aksi cepat
    const actions = node('div', 'grid grid-cols-3 gap-2 sm:pr-11');
    const route = node('a', actionClass, 'Petunjuk arah');
    route.href = d.directions;
    route.target = '_blank';
    route.rel = 'noopener';

    const fav = node('button', actionClass);
    fav.type = 'button';
    const favLabel = () => {
        fav.textContent = d.favorite ? '♥ Tersimpan' : '♡ Simpan';
        fav.setAttribute('aria-pressed', String(!!d.favorite));
    };
    favLabel();
    const favError = node('p', 'col-span-3 text-xs text-red-700');
    favError.setAttribute('role', 'alert');
    favError.hidden = true;
    const showFavError = (message) => { favError.textContent = message; favError.hidden = !message; };
    fav.addEventListener('click', async () => {
        if (d.favorite === null) { window.location = d.login_url; return; } // tamu: masuk dulu
        fav.disabled = true;
        showFavError('');
        try {
            const r = await fetch(d.favorite_url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            const j = await r.json().catch(() => ({}));
            if (r.ok) { d.favorite = j.favorited; favLabel(); }
            else if (r.status === 401) { window.location = d.login_url; }
            else { showFavError(actionError(r.status, j, 'Gagal menyimpan favorit. Coba lagi.')); }
        } catch {
            showFavError('Gagal menyimpan favorit. Periksa koneksi Anda.');
        } finally {
            fav.disabled = false;
        }
    });

    const share = node('button', actionClass, 'Bagikan');
    share.type = 'button';
    share.addEventListener('click', async () => {
        try {
            if (navigator.share) { await navigator.share({ title: d.name, url: d.url }); return; }
            await navigator.clipboard.writeText(d.url);
            share.textContent = 'Tautan disalin';
            setTimeout(() => { share.textContent = 'Bagikan'; }, 2000);
        } catch { /* dibatalkan pengguna atau izin papan klip ditolak */ }
    });
    actions.append(route, fav, share, favError);
    side.append(actions);

    // Info utama
    const info = node('dl', 'grid gap-3 sm:grid-cols-2');
    const status = node('span', d.status ? (d.status.open ? 'font-semibold text-emerald-700' : 'font-semibold text-ink-soft') : 'text-ink-muted',
        d.status ? `${d.status.open ? '● ' : '○ '}${d.status.label}` : 'Jam buka belum tersedia');
    info.append(infoRow('Status', status));
    info.append(infoRow('Jam hari ini', d.hours_today?.length ? d.hours_today.join(', ') : 'Tidak ada data'));

    const wifi = wifiBadge(d.wifi?.value, d.wifi?.votes);
    if (wifi) {
        const box = node('span', 'flex flex-col items-start gap-0.5');
        box.append(wifi, node('span', 'text-xs text-ink-muted', d.wifi.hint));
        info.append(infoRow('Koneksi Wi-Fi', box));
    } else {
        info.append(infoRow('Koneksi Wi-Fi', node('span', 'text-ink-muted', 'Belum ada penilaian')));
    }
    const start = priceBadge(d.starting_price?.amount, d.starting_price?.estimated);
    if (start) {
        const box = node('span', 'flex flex-col items-start gap-0.5');
        box.append(start);
        if (d.price) { box.append(node('span', 'text-xs text-ink-muted', `Kisaran ${d.price}`)); }
        if (d.starting_price.estimated) { box.append(node('span', 'text-xs text-ink-muted', `Perkiraan dari ${d.starting_price.votes} pengunjung`)); }
        info.append(infoRow('Harga', box));
    } else {
        info.append(infoRow('Harga', node('span', 'text-ink-muted', 'Belum tersedia')));
    }
    if (d.address) {
        const addr = infoRow('Alamat', d.address);
        addr.classList.add('sm:col-span-2');
        info.append(addr);
    }
    side.append(info);

    if (d.facilities?.length) { side.append(chips('Fasilitas', d.facilities, 'bg-surface-container text-ink-soft')); }
    if (d.suitable?.length) { side.append(chips('Cocok untuk', d.suitable, 'bg-amber-50 text-brand')); }

    if (d.photos?.length > 1) {
        const strip = node('div', 'flex gap-2 overflow-x-auto no-scrollbar');
        attachDragScroll(strip);
        for (const src of d.photos.slice(1)) {
            const img = node('img', 'size-16 shrink-0 rounded-xl object-cover');
            img.src = src;
            img.alt = `Foto ${d.name} dari pengunjung`;
            img.loading = 'lazy';
            strip.append(img);
        }
        side.append(strip);
    }

    const detail = node('a', 'mt-auto inline-flex min-h-11 items-center justify-center gap-1 rounded-xl bg-brand px-4 text-sm font-semibold text-white hover:bg-brand-strong', 'Lihat detail informasi →');
    detail.href = d.url;
    side.append(detail);

    body.replaceChildren(box, side);
    body.scrollTop = 0;
}

/**
 * Membuka jendela detail. `name` langsung tampil selama data dimuat; bila gagal, tersedia tautan ke halaman tempat.
 *
 * @param {string} summaryUrl  alamat JSON ringkasan tempat (route map.place)
 * @param {{name: string, fallbackUrl: string}} opts
 */
export async function openPlaceDetail(summaryUrl, { name, fallbackUrl }) {
    const dlg = dialog();
    request?.abort();
    request = new AbortController();
    const { signal } = request;

    loading(name);
    if (!dlg.open) {
        dlg.showModal();
        document.documentElement.classList.add('overflow-hidden');
    }

    try {
        const r = await fetch(summaryUrl, { headers: { Accept: 'application/json' }, signal });
        if (!r.ok) { throw new Error(`HTTP ${r.status}`); }
        const data = await r.json();
        if (!signal.aborted) { render(data); }
    } catch (e) {
        if (!signal.aborted) { failed(name, fallbackUrl); }
    }
}
