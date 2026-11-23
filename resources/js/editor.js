/**
 * Komponen Alpine untuk editor informasi tempat (FC-8, FC-12A) dan formulir usulan tempat (FC-9).
 * Pin lokasi berasal dari peta Leaflet (map.js) lewat event window "pin-moved"; kecamatan dan kandidat
 * duplikat dicek ke server dengan jeda 400 ms agar tidak memanggil server setiap ketukan.
 */

import { showLoader } from './loader';
import { reviewBodyProblem, reviewPriceProblem, reviewWords } from './place';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const RETRY_DELAYS = [2000, 4000, 8000];

export function placeEditor(cfg) {
    return {
        name: cfg.name ?? '',
        lat: cfg.lat,
        lng: cfg.lng,
        menu: cfg.menu ?? [],
        hours: (cfg.hours ?? []).map((h) => ({ ...h, all: h.opens_at === '00:00' && h.closes_at === '24:00' })),
        inCity: true,
        zone: 'inside',
        zoneMessage: null,
        district: cfg.district ?? null,
        candidates: [],
        timer: null,

        init() {
            window.addEventListener('pin-moved', (e) => {
                this.lat = e.detail.lat;
                this.lng = e.detail.lng;
                this.check();
            });
            if (cfg.checkUrl) { this.check(); }
        },

        locate() {
            if (!navigator.geolocation) {
                alert('Peramban ini tidak mendukung lokasi. Geser pin di peta secara manual.');
                return;
            }
            navigator.geolocation.getCurrentPosition(
                (p) => window.dispatchEvent(new CustomEvent('pin-set', { detail: { lat: p.coords.latitude, lng: p.coords.longitude } })),
                (e) => {
                    const reasons = {
                        1: 'Izin lokasi ditolak untuk situs ini. Klik ikon gembok di kiri kolom alamat, ubah "Lokasi" menjadi Izinkan, lalu muat ulang halaman.',
                        2: 'Lokasi perangkat tidak tersedia. Pastikan layanan lokasi Windows menyala (Pengaturan > Privasi & keamanan > Lokasi) dan Wi-Fi aktif.',
                        3: 'Pembacaan lokasi terlalu lama. Coba lagi, atau geser pin di peta secara manual.',
                    };
                    alert(reasons[e.code] ?? 'Lokasi perangkat tidak dapat dibaca. Geser pin di peta secara manual.');
                },
                { timeout: 15000, maximumAge: 60000 },
            );
        },

        check() {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.fetchCheck(), 400);
        },

        async fetchCheck() {
            if (!cfg.checkUrl) { return; }
            const q = new URLSearchParams({ name: this.name, lat: this.lat, lng: this.lng });
            try {
                const r = await fetch(cfg.checkUrl + '?' + q, { headers: { Accept: 'application/json' } });
                if (!r.ok) { return; }
                const j = await r.json();
                this.inCity = j.in_city;
                this.zone = j.zone ?? 'inside';
                this.zoneMessage = j.message ?? null;
                this.district = j.district;
                this.candidates = (j.candidates ?? []).filter((c) => !(c.type === 'place' && c.id === cfg.placeId));
            } catch { /* pemeriksaan hanya bantuan; server tetap memvalidasi saat disimpan */ }
        },

        addMenu() { this.menu.push({ name: '', price: '', is_signature: false }); },
        removeMenu(i) { this.menu.splice(i, 1); },
        addHour() { this.hours.push({ weekday: 1, opens_at: '08:00', closes_at: '22:00', all: false }); },
        removeHour(i) { this.hours.splice(i, 1); },
        opens(h) { return h.all ? '00:00' : h.opens_at; },
        closes(h) { return h.all ? '24:00' : h.closes_at; },
    };
}

export function submissionForm(cfg) {
    const draftKey = 'ulin.submission.draft';

    return {
        ...placeEditor({ ...cfg, hours: [] }),
        categoryId: '',
        address: '',
        isOwner: false,
        reviewRating: 0,
        reviewHover: 0,
        reviewBody: '',
        reviewWifi: null,
        reviewPrice: '',
        reviewWords() { return reviewWords(this.reviewBody); },
        reviewBodyProblem() { return reviewBodyProblem(this.reviewBody); },
        notDuplicate: false,
        sending: false,
        status: 'idle',
        message: '',
        key: crypto.randomUUID(), // satu kunci per pengiriman: kirim ulang tidak membuat usulan ganda

        init() {
            placeEditor(cfg).init.call(this);
            // Pulihkan draf lokal (FC-9C langkah 5).
            try {
                const d = JSON.parse(localStorage.getItem(draftKey) ?? 'null');
                if (d) { this.name = d.name ?? this.name; this.categoryId = d.categoryId ?? ''; this.address = d.address ?? ''; }
            } catch { /* abaikan */ }
        },

        saveDraft() {
            try { localStorage.setItem(draftKey, JSON.stringify({ name: this.name, categoryId: this.categoryId, address: this.address })); } catch { /* abaikan */ }
        },

        // Tempat yang sama persis di lokasi yang sama sudah ada: tidak boleh diusulkan lagi (server juga menolak).
        get blocking() {
            return this.candidates.filter((c) => c.blocking);
        },

        get warnings() {
            return this.candidates.filter((c) => !c.blocking);
        },

        get blocked() {
            return !this.inCity || this.blocking.length > 0 || (this.warnings.length > 0 && !this.notDuplicate);
        },

        async submit(form) {
            if (this.blocked) { return; }
            if (this.reviewRating > 0 && this.reviewBodyProblem()) {
                this.status = 'error'; this.message = this.reviewBodyProblem();
                return;
            }
            if (this.reviewRating > 0 && reviewPriceProblem(this.reviewPrice)) {
                this.status = 'error'; this.message = reviewPriceProblem(this.reviewPrice);
                return;
            }
            this.sending = true; this.status = 'sending'; this.message = '';
            this.saveDraft();
            const fd = new FormData(form);
            fd.set('submission_key', this.key);

            for (let attempt = 0; ; attempt++) {
                let response = null;
                try {
                    response = await fetch(form.action, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
                } catch { /* jaringan putus: coba lagi di bawah */ }

                if (response?.ok) {
                    const j = await response.json();
                    try { localStorage.removeItem(draftKey); } catch { /* abaikan */ }
                    showLoader();
                    window.location = j.redirect;
                    return;
                }
                if (response && response.status < 500) {
                    const j = await response.json().catch(() => ({}));
                    this.status = 'error';
                    this.message = j.errors ? Object.values(j.errors).flat()[0] : (j.message ?? 'Usulan tidak dapat dikirim.');
                    this.sending = false;
                    return;
                }
                if (attempt >= RETRY_DELAYS.length) {
                    this.status = 'error';
                    this.message = 'Usulan belum terkirim. Isian disimpan sebagai draf di perangkat ini; tekan "Kirim usulan" untuk mencoba lagi.';
                    this.sending = false;
                    return;
                }
                this.status = 'retry';
                this.message = `Koneksi bermasalah. Mengirim ulang otomatis (percobaan ${attempt + 1} dari ${RETRY_DELAYS.length})…`;
                await new Promise((resolve) => setTimeout(resolve, RETRY_DELAYS[attempt]));
            }
        },
    };
}
