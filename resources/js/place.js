/**
 * Komponen Alpine halaman detail tempat: aksi tempat (favorit, laporan, klaim) dan formulir review.
 * Validasi di sini hanya kemudahan; sumber kebenarannya tetap validasi server (StoreReviewRequest).
 */

import { actionError } from './place-detail';
import { MAX_PICK_BYTES, MAX_UPLOAD_BYTES, shrinkImage } from './image-shrink';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const DRAFT_TTL_MS = 24 * 60 * 60 * 1000; // draf rating disimpan 24 jam (FC-4A)
const RETRY_DELAYS = [2000, 4000, 8000]; // jeda bertahap kirim ulang (FC-4C)
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

const storage = {
    get(key) {
        try { return JSON.parse(localStorage.getItem(key) ?? 'null'); } catch { return null; }
    },
    set(key, value) {
        try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* penyimpanan dimatikan: abaikan */ }
    },
    remove(key) {
        try { localStorage.removeItem(key); } catch { /* abaikan */ }
    },
};

export function placePage(cfg) {
    return {
        ...cfg,
        busy: false,
        reportOpen: false,
        claimOpen: false,
        reviewReport: { open: false, action: '' },
        favoriteError: '',

        csrf,

        openReport() { this.reportOpen = true; },
        openClaim() { this.claimOpen = true; },
        openReportReview(action) {
            if (!this.authed) { window.location = this.loginUrl; return; }
            this.reviewReport = { open: true, action };
        },

        async toggleFavorite() {
            if (!this.authed) { window.location = this.loginUrl; return; }
            this.busy = true;
            this.favoriteError = '';
            try {
                const r = await fetch(this.favoriteUrl, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
                const j = await r.json().catch(() => ({}));
                if (r.ok) { this.favorited = j.favorited; }
                else if (r.status === 401) { window.location = this.loginUrl; }
                else { this.favoriteError = actionError(r.status, j, 'Gagal menyimpan favorit. Coba lagi.'); }
            } catch {
                this.favoriteError = 'Gagal menyimpan favorit. Periksa koneksi Anda.';
            } finally {
                this.busy = false;
            }
        },
    };
}

/** Aturan teks review (sama dengan server): kosong, atau 4 karakter sampai 200 kata. */
export const REVIEW_MIN_CHARS = 4;
export const REVIEW_MAX_WORDS = 200;

export function reviewWords(text) {
    const t = (text ?? '').trim();
    return t === '' ? 0 : t.split(/\s+/u).length;
}

export function reviewBodyProblem(text) {
    const t = (text ?? '').trim();
    if (t.length > 0 && t.length < REVIEW_MIN_CHARS) { return 'Teks review minimal 4 karakter, atau kosongkan saja.'; }
    if (reviewWords(t) > REVIEW_MAX_WORDS) { return 'Teks review paling banyak 200 kata.'; }
    return '';
}

/** "25.000" → 25000; kosong → null. */
export function priceValue(text) {
    const digits = String(text ?? '').replace(/\D/g, '');
    return digits === '' ? null : Number(digits);
}

/** Aturan harga mulai dari (sama dengan server): kosong, atau Rp1.000 sampai Rp10.000.000. */
export function reviewPriceProblem(text) {
    const v = priceValue(text);
    if (v !== null && (v < 1000 || v > 10000000)) { return 'Harga mulai dari harus antara Rp1.000 dan Rp10.000.000.'; }
    return '';
}

export function reviewForm(cfg) {
    return {
        ...cfg,
        hover: 0,
        photos: [],
        sending: false,
        done: false,
        agree: false,
        publicId: '',
        status: 'idle',
        message: '',
        attempts: 0,
        key: crypto.randomUUID(), // satu kunci per pengiriman: kirim ulang tidak membuat review ganda
        photoSeq: 0,

        get draftKey() { return 'ulin.draft.' + this.slug; },

        init() {
            // Pulihkan rating yang dipilih sebelum login (A1), selama belum lewat 24 jam.
            if (!this.rating) {
                const d = storage.get(this.draftKey);
                if (d && Date.now() - d.at < DRAFT_TTL_MS) {
                    this.rating = d.rating;
                } else if (d) {
                    storage.remove(this.draftKey);
                }
            }
        },

        setRating(n) {
            this.rating = n;
            storage.set(this.draftKey, { rating: n, at: Date.now() });
            if (!this.authed) { window.location = this.loginUrl; }
        },

        words() { return reviewWords(this.body); },

        bodyProblem() { return reviewBodyProblem(this.body); },

        toggleTag(tag) {
            this.tags = this.tags.includes(tag) ? this.tags.filter((t) => t !== tag) : [...this.tags, tag];
        },

        async addFiles(fileList) {
            for (const file of Array.from(fileList)) {
                const item = { key: ++this.photoSeq, url: '', state: 'uploading', token: null, error: '' };
                this.photos.push(item);
                const slot = this.photos[this.photos.length - 1];

                if (this.keep.length + this.photos.filter((p) => p.state !== 'error').length > 5) {
                    slot.state = 'error'; slot.error = 'Maksimal 5 foto.';
                    continue;
                }
                if (!ALLOWED_TYPES.includes(file.type)) {
                    slot.state = 'error'; slot.error = 'Format harus JPG, PNG, atau WEBP.';
                    continue;
                }
                if (file.size > MAX_PICK_BYTES) {
                    slot.state = 'error'; slot.error = 'Ukuran foto lebih dari 25 MB.';
                    continue;
                }

                slot.url = URL.createObjectURL(file);
                // Foto HP (2–12 MB) diperkecil dulu di perangkat (± 300 KB–1 MB) agar unggahan cepat dan muat batas server.
                const upload = await shrinkImage(file);
                if (upload.size > MAX_UPLOAD_BYTES) {
                    slot.state = 'error'; slot.error = 'Foto terlalu besar dan tidak dapat diperkecil. Gunakan foto lain.';
                    continue;
                }
                const fd = new FormData();
                fd.append('photo', upload);
                try {
                    const r = await fetch(this.photoUrl, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
                    const j = await r.json().catch(() => ({}));
                    if (r.ok) {
                        slot.token = j.token; slot.state = 'done';
                    } else {
                        slot.state = 'error';
                        slot.error = j.errors?.photo?.[0] ?? j.message ?? 'Gagal mengunggah.';
                    }
                } catch {
                    slot.state = 'error'; slot.error = 'Gagal mengunggah. Periksa koneksi.';
                }
            }
        },

        validate() {
            if (!this.authed) { return 'Masuk dulu untuk mengirim review.'; }
            if (this.rating < 1 || this.rating > 5) { return 'Pilih rating 1–5 bintang.'; }
            if (!this.agree) { return 'Centang pernyataan di atas sebelum mengirim review.'; }
            const problem = this.bodyProblem();
            if (problem) { return problem; }
            const priceProblem = reviewPriceProblem(this.price);
            if (priceProblem) { return priceProblem; }
            if (this.photos.some((p) => p.state === 'uploading')) { return 'Tunggu hingga foto selesai diunggah.'; }
            return '';
        },

        payload() {
            return {
                rating: this.rating,
                body: this.body.trim() || null,
                suitability: this.tags,
                wifi_speed: this.wifi || null,
                has_socket: this.socket ?? null,
                price_from: priceValue(this.price),
                photo_tokens: this.photos.filter((p) => p.state === 'done').map((p) => p.token),
                keep_photos: this.keep.map((k) => k.id),
                submission_key: this.key,
            };
        },

        async submit() {
            if (!this.authed) { this.setRating(this.rating || 0); return; }
            const problem = this.validate();
            if (problem) { this.status = 'error'; this.message = problem; return; }
            this.attempts = 0;
            await this.send();
        },

        retryNow() { this.attempts = 0; return this.send(); },

        async send() {
            this.sending = true; this.status = 'sending'; this.message = '';
            const body = JSON.stringify(this.payload());

            while (true) {
                let response = null;
                try {
                    response = await fetch(this.action, {
                        method: this.method,
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                        body,
                    });
                } catch { /* jaringan putus: dicoba ulang di bawah */ }

                if (response && response.ok) { return this.succeeded(await response.json()); }

                if (response && response.status < 500) {
                    // Galat yang tidak akan sembuh dengan mengulang (validasi, sesi, izin).
                    const j = await response.json().catch(() => ({}));
                    this.status = 'error';
                    this.message = j.errors ? Object.values(j.errors).flat()[0] : (j.message ?? 'Review tidak dapat dikirim.');
                    if (response.status === 419) { this.message = 'Sesi berakhir. Muat ulang halaman lalu kirim lagi.'; }
                    this.sending = false;
                    return;
                }

                // E2: jaringan putus atau server gagal. Rollback sudah terjadi di server; isian aman sebagai draf.
                storage.set('ulin.pending.' + this.slug, { payload: JSON.parse(body), at: Date.now() });
                if (this.attempts >= RETRY_DELAYS.length) {
                    this.status = 'error';
                    this.message = 'Review Anda tertunda dan belum terkirim. Isian disimpan di perangkat ini; tekan "Coba lagi".';
                    this.sending = false;
                    return;
                }
                this.status = 'retry';
                this.message = `Koneksi bermasalah. Mengirim ulang otomatis (percobaan ${this.attempts + 1} dari ${RETRY_DELAYS.length})…`;
                await new Promise((resolve) => setTimeout(resolve, RETRY_DELAYS[this.attempts]));
                this.attempts++;
            }
        },

        succeeded(j) {
            const wasUpdate = this.method === 'PUT';
            storage.remove(this.draftKey);
            storage.remove('ulin.pending.' + this.slug);

            // Tampilkan review di daftar tanpa memuat ulang halaman (AC US3-5).
            document.getElementById('review-' + j.public_id)?.remove();
            const list = document.querySelector('#review-list [x-ref="items"]');
            list?.insertAdjacentHTML('afterbegin', j.html);
            document.querySelector('#review-list [x-ref="empty"]')?.remove();
            const summary = document.getElementById('review-summary');
            if (summary && j.review_count) { summary.textContent = j.review_count + ' review'; }

            // Setelah sukses, formulir beralih ke mode perbarui (review menjadi versi baru bila diubah lagi).
            this.action = j.update_url; this.method = 'PUT';
            this.key = crypto.randomUUID();
            this.keep = j.photos ?? [];
            this.photos = [];
            this.status = 'ok';
            this.message = wasUpdate ? 'Review Anda berhasil diperbarui.' : 'Review berhasil terkirim. Terima kasih!';
            this.publicId = j.public_id;
            this.done = true;
            this.sending = false;
            this.$nextTick(() => this.$refs.success?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
        },
    };
}
