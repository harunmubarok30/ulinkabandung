import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import iconUrl from 'leaflet/dist/images/marker-icon.png';
import iconRetinaUrl from 'leaflet/dist/images/marker-icon-2x.png';
import shadowUrl from 'leaflet/dist/images/marker-shadow.png';
import { formatNumber, node, openPlaceDetail, priceBadge, ratingLine, wifiBadge } from './place-detail';

// Vite memberi nama berkas baru pada gambar, jadi alamat ikon bawaan Leaflet harus diberi tahu.
L.Icon.Default.mergeOptions({ iconUrl, iconRetinaUrl, shadowUrl });

// Pusat Kota Bandung (rancangan keputusan 12: titik acuan bila tidak ada tempat atau GPS).
const BANDUNG = [-6.9175, 107.6191];

// Tile OpenStreetMap standar. Atribusi wajib (lisensi ODbL) dan kebijakan tile OSM: tanpa unduh massal.
const TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

// Citra satelit dari Esri World Imagery (atribusi wajib). Di atas zoom 18 gambar diperbesar, bukan diminta lagi,
// karena citra lebih rinci tidak selalu tersedia.
const SATELLITE_TILES = 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}';
const SATELLITE_ATTRIBUTION = 'Citra &copy; <a href="https://www.esri.com">Esri</a>, Maxar, Earthstar Geographics';

function baseMap(el, center, zoom, options = {}) {
    const map = L.map(el, options).setView(center, zoom);
    const streets = L.tileLayer(TILES, { maxZoom: 19, attribution: ATTRIBUTION }).addTo(map);
    const satellite = L.tileLayer(SATELLITE_TILES, { maxZoom: 19, maxNativeZoom: 18, attribution: SATELLITE_ATTRIBUTION });
    // Citra satelit baru diunduh kalau pengunjung memilihnya.
    L.control.layers({ Peta: streets, Satelit: satellite }, null, { position: 'topleft', collapsed: false }).addTo(map);

    // Ukuran kontainer bisa belum final saat skrip jalan (CSS/tata letak belum selesai),
    // sehingga ukuran dihitung ulang setiap kontainer berubah, bukan sekali saja.
    window.addEventListener('load', () => map.invalidateSize());
    if ('ResizeObserver' in window) {
        new ResizeObserver(() => map.invalidateSize()).observe(el);
    }

    return map;
}

// Info singkat saat kursor di atas titik hanya untuk perangkat dengan kursor (mouse/touchpad). Di layar sentuh
// tidak ada "hover", jadi ketukan langsung membuka jendela detail.
const canHover = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

/**
 * Info singkat saat kursor di atas titik: nama, kategori · kecamatan, dan rating. Memakai <div>, bukan <p>,
 * karena Leaflet memberi margin besar pada <p> di dalam tooltip/popup.
 *
 * @param {{name: string, category?: string, district?: string, rating: ?number, reviews: number}} p
 */
function placeTip(p) {
    const card = node('div', 'w-56 max-w-full text-stone-900');
    card.append(node('div', 'text-sm font-semibold leading-snug', p.name));
    const meta = [p.category, p.district].filter(Boolean).join(' · ');
    if (meta) { card.append(node('div', 'mt-0.5 text-xs text-stone-500', meta)); }
    const rating = ratingLine(p.rating, p.reviews);
    rating.classList.add('mt-1.5');
    card.append(rating);
    const badges = [wifiBadge(p.wifi), priceBadge(p.price, p.priceEstimated)].filter(Boolean);
    if (badges.length) {
        const row = node('div', 'mt-1.5 flex flex-wrap gap-1');
        row.append(...badges);
        card.append(row);
    }
    card.append(node('div', 'mt-1.5 text-[11px] text-stone-400', 'Klik untuk melihat detail'));

    return card;
}

/**
 * Titik tempat yang interaktif: kursor di atasnya menampilkan info singkat, klik/ketuk membuka jendela detail.
 *
 * @param {L.Layer} layer  penanda Leaflet (marker atau circleMarker)
 * @param {{name: string, slug: string, url: string, category?: string, district?: string, rating: ?number, reviews: number}} p
 * @param {string} detailUrl  alamat JSON detail dengan "__slug__"
 */
function interactive(layer, p, detailUrl, onSelect = null) {
    if (canHover) {
        layer.bindTooltip(() => placeTip(p), { direction: 'top', offset: [0, -8], opacity: 1, className: 'place-tip' });
    }
    layer.on('click', () => {
        setTimeout(() => layer.closeTooltip(), 0); // Leaflet juga membuka tooltip saat klik; tutup setelahnya
        if (onSelect) { onSelect(p, detailUrl.replace('__slug__', encodeURIComponent(p.slug))); return; }
        openPlaceDetail(detailUrl.replace('__slug__', encodeURIComponent(p.slug)), { name: p.name, fallbackUrl: p.url });
    });

    return layer;
}

/**
 * Menampilkan peta OpenStreetMap (Leaflet) berisi penanda tempat.
 *
 * @param {HTMLElement} el   elemen peta; data-markers berisi JSON [{lat, lng, name, url, slug?, category?, district?, rating?, reviews?}].
 *                           Bila ada `slug` dan data-detail-url (halaman cari), penanda interaktif seperti peta beranda;
 *                           bila tidak (halaman tempat itu sendiri), cukup nama tempat.
 */
export function initPlacesMap(el) {
    const markers = JSON.parse(el.dataset.markers || '[]');
    const map = baseMap(el, BANDUNG, 12);

    const points = [];
    for (const m of markers) {
        const marker = L.marker([m.lat, m.lng], { title: m.name, alt: m.name });
        if (m.slug && el.dataset.detailUrl) {
            interactive(marker, m, el.dataset.detailUrl);
        } else {
            if (m.url) {
                const link = node('a', '', m.name);
                link.href = m.url;
                marker.bindPopup(link);
            } else {
                marker.bindPopup(node('span', 'font-semibold', m.name)); // usulan yang belum punya halaman tempat
            }
        }
        marker.addTo(map);
        points.push([m.lat, m.lng]);
    }

    const fit = () => {
        map.invalidateSize();
        if (points.length) {
            map.fitBounds(points, { padding: [30, 30], maxZoom: 16, animate: false });
        }
    };
    fit();
    window.addEventListener('load', fit);
    if ('ResizeObserver' in window) {
        new ResizeObserver(fit).observe(el);
    }

    return map;
}

// Pengelompokan titik di peta beranda: sel sebesar ini (piksel layar) menjadi satu gelembung berangka.
const CLUSTER_CELL_PX = 60;
// Pada zoom ini ke atas titik tidak lagi dikelompokkan (gelembung tidak bisa diperbesar lebih jauh).
const CLUSTER_MAX_ZOOM = 17;
const FALLBACK_COLOR = '#57534e';
// Warna gelembung bila beberapa kategori tampil; bila hanya satu kategori dipilih, gelembung memakai warna kategori itu.
const CLUSTER_COLOR = '#d97706';

/**
 * Peta sebaran seluruh tempat di beranda. Titik diambil dari data-url (JSON ringkas), lalu dikelompokkan di browser
 * menjadi gelembung berangka (tanpa pustaka tambahan); klik gelembung untuk memperbesar, klik titik untuk membuka tempatnya.
 * Tombol kategori di atas peta menyaring titik: ketukan pertama menampilkan hanya kategori itu, ketukan berikutnya
 * menambah atau mengurangi kategori, dan "Semua" mengembalikan semuanya.
 *
 * @param {HTMLElement} el  elemen peta; data-url = alamat JSON titik, data-place-url = alamat tempat dengan "__slug__"
 */
export function initHomeMap(el) {
    const countEl = document.getElementById('home-map-count');
    const legendEl = document.getElementById('home-map-legend');
    const map = baseMap(el, BANDUNG, 12, { preferCanvas: true });
    const layer = L.layerGroup().addTo(map);
    const colors = {};
    const active = new Set();
    let categories = [];
    let points = [];
    let districts = {};
    const categoryNames = {};
    const chips = [];

    // Data tampilan titik disusun saat titik digambar; info singkat dan jendela detail dibuat saat dibutuhkan saja.
    const placeInfo = (p) => ({
        name: p.name,
        slug: p.slug,
        url: el.dataset.placeUrl.replace('__slug__', encodeURIComponent(p.slug)),
        category: categoryNames[p.cat],
        district: districts[p.district],
        rating: p.rating,
        reviews: p.reviews,
        wifi: p.wifi,
        price: p.price,
        priceEstimated: p.priceEstimated,
    });

    // Halaman Jelajah: ketukan pada titik mengisi kartu bawah (event "place-selected"), bukan membuka jendela detail.
    const onSelect = el.dataset.sheet === '1'
        ? (p, summaryUrl) => window.dispatchEvent(new CustomEvent('place-selected', { detail: { slug: p.slug, name: p.name, summaryUrl } }))
        : null;

    const visiblePoints = () => points.filter((p) => active.has(p.cat));

    const draw = () => {
        layer.clearLayers();
        const zoom = map.getZoom();
        const shown = visiblePoints();
        const soloCategory = active.size === 1 ? [...active][0] : null;
        const bubbleColor = (soloCategory !== null && colors[soloCategory]) || CLUSTER_COLOR;
        const bounds = map.getBounds().pad(0.25);
        const inView = shown.filter((p) => bounds.contains([p.lat, p.lng]));
        if (countEl) {
            countEl.textContent = `Menampilkan ${formatNumber(inView.length)} dari ${formatNumber(shown.length)} tempat`;
        }

        const cells = new Map();
        for (const p of inView) {
            const px = map.project([p.lat, p.lng], zoom);
            const key = `${Math.floor(px.x / CLUSTER_CELL_PX)}:${Math.floor(px.y / CLUSTER_CELL_PX)}`;
            if (!cells.has(key)) { cells.set(key, []); }
            cells.get(key).push(p);
        }

        for (const group of cells.values()) {
            if (group.length === 1 || zoom >= CLUSTER_MAX_ZOOM) {
                for (const p of group) {
                    interactive(L.circleMarker([p.lat, p.lng], {
                        radius: 7, weight: 2, color: '#ffffff', fillColor: colors[p.cat] ?? FALLBACK_COLOR, fillOpacity: 0.95,
                    }), placeInfo(p), el.dataset.detailUrl, onSelect).addTo(layer);
                }
                continue;
            }

            const lat = group.reduce((s, p) => s + p.lat, 0) / group.length;
            const lng = group.reduce((s, p) => s + p.lng, 0) / group.length;
            const size = group.length < 10 ? 34 : (group.length < 100 ? 42 : 52);
            const icon = L.divIcon({
                className: '',
                iconSize: [size, size],
                html: `<div class="flex h-full w-full items-center justify-center rounded-full border-2 border-white text-xs font-bold text-white shadow-md" style="background-color:${bubbleColor}">${group.length}</div>`,
            });
            L.marker([lat, lng], { icon, keyboard: true, title: `${group.length} tempat, klik untuk memperbesar` })
                .on('click', () => map.fitBounds(L.latLngBounds(group.map((p) => [p.lat, p.lng])), { padding: [40, 40], maxZoom: CLUSTER_MAX_ZOOM }))
                .addTo(layer);
        }
    };

    const syncLegend = () => {
        const all = active.size === categories.length;
        for (const chip of chips) {
            const on = chip.disabled ? false : (chip.dataset.cat === 'all' ? all : active.has(Number(chip.dataset.cat)));
            chip.setAttribute('aria-pressed', String(on));
            chip.classList.remove('border-line/70', 'bg-white', 'text-ink', 'shadow-2xs', 'border-line/40', 'bg-surface-container', 'text-ink-muted');
            chip.classList.add(...(on ? ['border-line/70', 'bg-white', 'text-ink', 'shadow-2xs'] : ['border-line/40', 'bg-surface-container', 'text-ink-muted']));
            chip.querySelector('[data-dot]')?.classList.toggle('opacity-40', !on);
        }
    };

    // Setelah penyaringan berubah, peta diarahkan ke titik yang tampil supaya hasilnya langsung terlihat.
    const refocus = () => {
        syncLegend();
        const shown = visiblePoints();
        if (shown.length) {
            map.fitBounds(shown.map((p) => [p.lat, p.lng]), { padding: [30, 30], maxZoom: 13, animate: false });
        }
        draw();
    };

    const showAll = () => {
        active.clear();
        for (const c of categories) { active.add(c.id); }
    };

    const toggleCategory = (id) => {
        if (active.size === categories.length) {
            active.clear();
            active.add(id);
        } else if (active.has(id)) {
            active.delete(id);
            if (active.size === 0) { showAll(); }
        } else {
            active.add(id);
        }
        refocus();
    };

    const addChip = (id, label, color, count) => {
        const chip = document.createElement('button');
        chip.type = 'button';
        chip.dataset.cat = String(id);
        chip.className = 'inline-flex min-h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors hover:border-brand-container';
        if (color) {
            const dot = document.createElement('span');
            dot.dataset.dot = '';
            dot.className = 'inline-block h-3 w-3 rounded-full border border-white shadow';
            dot.style.backgroundColor = color;
            chip.append(dot);
        }
        const total = document.createElement('span');
        total.className = 'text-[11px] font-normal text-ink-muted';
        total.textContent = formatNumber(count);
        chip.append(document.createTextNode(label), total);
        if (id !== 'all' && count === 0) { // kategori tanpa tempat: ada, tetapi tidak ada yang bisa ditampilkan
            chip.disabled = true;
            chip.title = 'Belum ada tempat di kategori ini';
            chip.classList.add('cursor-not-allowed', 'opacity-60');
        }
        chip.addEventListener('click', () => {
            if (id === 'all') { showAll(); refocus(); } else { toggleCategory(id); }
        });
        chips.push(chip);
        legendEl?.appendChild(chip);
    };

    fetch(el.dataset.url, { headers: { Accept: 'application/json' } })
        .then((r) => (r.ok ? r.json() : Promise.reject(new Error('gagal memuat titik'))))
        .then((data) => {
            points = data.points.map(([lat, lng, name, slug, cat, district, rating, reviews, wifi, price, priceEstimated]) => (
                { lat, lng, name, slug, cat, district, rating, reviews, wifi, price, priceEstimated: priceEstimated === 1 }));
            categories = data.categories;
            districts = data.districts ?? {};
            for (const c of categories) { colors[c.id] = c.color; categoryNames[c.id] = c.name; }
            showAll();

            addChip('all', 'Semua', null, points.length);
            for (const c of categories) {
                addChip(c.id, c.name, c.color, points.filter((p) => p.cat === c.id).length);
            }
            syncLegend();

            if (points.length) {
                map.fitBounds(points.map((p) => [p.lat, p.lng]), { padding: [30, 30], maxZoom: 13, animate: false });
            }
            map.on('moveend', draw);
            draw();
        })
        .catch(() => {
            if (countEl) { countEl.textContent = 'Peta tidak dapat dimuat. Muat ulang halaman.'; }
        });

    return map;
}

/**
 * Peta dengan satu pin yang dapat digeser atau diketuk (usulan tempat, editor tempat; FC-9A, FC-12A).
 * Koordinat dikirim lewat event window "pin-moved" {lat, lng} yang didengarkan komponen Alpine.
 *
 * @param {HTMLElement} el  elemen peta; data-lat dan data-lng berisi posisi awal
 */
export function initPinPicker(el) {
    const start = [parseFloat(el.dataset.lat) || BANDUNG[0], parseFloat(el.dataset.lng) || BANDUNG[1]];
    const map = baseMap(el, start, el.dataset.zoom ? parseInt(el.dataset.zoom, 10) : 16);
    const marker = L.marker(start, { draggable: true }).addTo(map);

    const emit = (latlng) => window.dispatchEvent(new CustomEvent('pin-moved', {
        detail: { lat: +latlng.lat.toFixed(6), lng: +latlng.lng.toFixed(6) },
    }));

    marker.on('dragend', () => emit(marker.getLatLng()));
    map.on('click', (e) => { marker.setLatLng(e.latlng); emit(e.latlng); });

    // Tombol "Gunakan lokasi saya" memicu event ini.
    window.addEventListener('pin-set', (e) => {
        const ll = L.latLng(e.detail.lat, e.detail.lng);
        marker.setLatLng(ll);
        map.setView(ll, Math.max(map.getZoom(), 16));
        emit(ll);
    });

    return map;
}
