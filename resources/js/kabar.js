/**
 * Kabar Wargi: kartu postingan (suka, ketuk dua kali pada foto, geser foto, bagikan, simpan tempat, komentar cepat),
 * linimasa (muat lanjutan otomatis), penyusun postingan (unggah foto bertahap, tautkan tempat), laporan, dan toast.
 * Semua aksi tetap punya jalan cadangan tanpa JavaScript (tautan atau formulir biasa).
 */
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const DOUBLE_TAP_MS = 300;
const MAX_SIDE = 2000;
const SHRINK_ABOVE_BYTES = 1.5 * 1024 * 1024;
const MAX_PICK_BYTES = 20 * 1024 * 1024;
const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

export const toast = (message, tone = 'ok') => window.dispatchEvent(new CustomEvent('toast', { detail: { message, tone } }));

async function postJson(url, body = {}, method = 'POST') {
    const r = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: method === 'DELETE' ? undefined : JSON.stringify(body),
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) {
        const first = j.errors ? Object.values(j.errors)[0]?.[0] : null;
        throw new Error(first ?? j.message ?? 'Terjadi kesalahan. Coba lagi.');
    }
    return j;
}

/** Foto besar dari kamera HP diperkecil di perangkat (sisi terpanjang 2000 px, JPEG) agar unggahan cepat dan muat batas server. */
async function shrink(file) {
    if (!ALLOWED_TYPES.includes(file.type) || typeof createImageBitmap !== 'function') { return file; }
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
        if (scale === 1 && file.size <= SHRINK_ABOVE_BYTES) { bitmap.close?.(); return file; }
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close?.();
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.86));
        return blob ? new File([blob], 'foto.jpg', { type: 'image/jpeg' }) : file;
    } catch {
        return file;
    }
}

export function toaster() {
    return {
        items: [],
        seq: 0,
        push({ message, tone = 'ok' }) {
            const id = ++this.seq;
            this.items.push({ id, message, tone });
            setTimeout(() => { this.items = this.items.filter((t) => t.id !== id); }, 3200);
        },
    };
}

export function kabarPost(cfg) {
    return {
        liked: Boolean(cfg.liked),
        likes: Number(cfg.likes ?? 0),
        comments: Number(cfg.comments ?? 0),
        saved: Boolean(cfg.saved),
        slide: 0,
        slides: Number(cfg.slides ?? 0),
        burst: false,
        pop: false,
        expanded: false,
        liking: false,
        comment: '',
        sending: false,
        lastTap: 0,

        needLogin(message) {
            toast(message ?? 'Masuk dulu untuk ikut berinteraksi.', 'info');
            setTimeout(() => { window.location.href = cfg.loginUrl; }, 900);
        },

        async toggleLike() {
            if (!cfg.authed) { this.needLogin('Masuk dulu untuk menyukai postingan ini.'); return; }
            if (this.liking) { return; }
            this.liking = true;
            const before = { liked: this.liked, likes: this.likes };
            this.liked = !this.liked;
            this.likes += this.liked ? 1 : -1;
            if (this.liked) { this.pop = false; this.$nextTick(() => { this.pop = true; }); }
            try {
                const j = await postJson(cfg.likeUrl);
                this.liked = j.liked;
                this.likes = j.likes;
            } catch (e) {
                Object.assign(this, before);
                toast(e.message, 'error');
            }
            this.liking = false;
        },

        /** Ketuk dua kali pada foto = suka (seperti aplikasi berbagi foto); ketukan pertama tidak melakukan apa-apa. */
        tapPhoto() {
            const now = Date.now();
            if (now - this.lastTap < DOUBLE_TAP_MS) {
                this.lastTap = 0;
                this.burst = false;
                this.$nextTick(() => { this.burst = true; });
                if (!this.liked) { this.toggleLike(); }
                return;
            }
            this.lastTap = now;
        },

        onScroll(el) {
            this.slide = Math.round(el.scrollLeft / Math.max(1, el.clientWidth));
        },

        go(i) {
            const el = this.$refs.track;
            if (!el) { return; }
            const target = Math.max(0, Math.min(this.slides - 1, i));
            el.scrollTo({ left: target * el.clientWidth, behavior: 'smooth' });
        },

        async share() {
            const data = { title: cfg.title, text: cfg.title, url: cfg.shareUrl };
            try {
                if (navigator.share) { await navigator.share(data); return; }
                await navigator.clipboard.writeText(cfg.shareUrl);
                toast('Tautan postingan disalin.');
            } catch (e) {
                if (e?.name !== 'AbortError') { toast('Tautan: ' + cfg.shareUrl, 'info'); }
            }
        },

        async toggleSave() {
            if (!cfg.authed) { this.needLogin('Masuk dulu untuk menyimpan tempat.'); return; }
            try {
                const j = await postJson(cfg.saveUrl);
                this.saved = Boolean(j.favorited);
                toast(this.saved ? 'Tempat disimpan ke Tersimpan.' : 'Tempat dihapus dari Tersimpan.');
            } catch (e) {
                toast(e.message, 'error');
            }
        },

        async sendComment() {
            const body = this.comment.trim();
            if (!body || this.sending) { return; }
            this.sending = true;
            try {
                const j = await postJson(cfg.commentUrl, { body });
                this.comments = j.comments;
                this.comment = '';
                if (this.$refs.preview) { this.$refs.preview.innerHTML = j.html; }
                toast('Komentar Anda sudah tayang.');
            } catch (e) {
                toast(e.message, 'error');
            }
            this.sending = false;
        },
    };
}

/** Linimasa: muat halaman berikutnya saat pengguna mendekati akhir daftar, tombol "Muat kabar lainnya" sebagai cadangan. */
export function kabarFeed(cfg) {
    return {
        next: cfg.next ?? null,
        loading: false,
        failed: false,

        init() {
            if (!('IntersectionObserver' in window) || !this.$refs.sentinel) { return; }
            const observer = new IntersectionObserver((entries) => {
                if (entries.some((e) => e.isIntersecting)) { this.more(); }
            }, { rootMargin: '600px' });
            observer.observe(this.$refs.sentinel);
        },

        async more() {
            if (!this.next || this.loading) { return; }
            this.loading = true;
            this.failed = false;
            try {
                const r = await fetch(this.next, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
                if (!r.ok) { throw new Error(String(r.status)); }
                const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
                const items = doc.querySelector('#feed-items');
                for (const node of Array.from(items?.children ?? [])) { this.$refs.items.appendChild(document.importNode(node, true)); }
                this.next = doc.querySelector('[data-feed-next]')?.getAttribute('data-feed-next') || null;
            } catch {
                this.failed = true;
            }
            this.loading = false;
        },
    };
}

export function postComposer(cfg) {
    return {
        body: cfg.body ?? '',
        category: cfg.category ?? '',
        place: cfg.place ?? null,
        photos: [],
        seq: 0,
        query: '',
        results: [],
        searching: false,
        searchTimer: null,
        submitting: false,
        error: '',
        maxBody: cfg.maxBody,
        maxPhotos: cfg.maxPhotos,

        get uploading() { return this.photos.some((p) => p.state === 'uploading'); },
        get ready() { return this.photos.filter((p) => p.state === 'done'); },
        get count() { return this.body.length; },

        async addFiles(fileList) {
            for (const original of Array.from(fileList)) {
                if (this.photos.filter((p) => p.state !== 'error').length >= this.maxPhotos) {
                    toast(`Maksimal ${this.maxPhotos} foto per postingan.`, 'error');
                    break;
                }
                const item = { key: ++this.seq, url: '', state: 'uploading', token: null, error: '' };
                this.photos.push(item);
                const slot = this.photos[this.photos.length - 1];
                if (!ALLOWED_TYPES.includes(original.type)) { slot.state = 'error'; slot.error = 'Format harus JPG, PNG, atau WEBP.'; continue; }
                if (original.size > MAX_PICK_BYTES) { slot.state = 'error'; slot.error = 'Ukuran foto terlalu besar.'; continue; }

                slot.url = URL.createObjectURL(original);
                const file = await shrink(original);
                const fd = new FormData();
                fd.append('photo', file);
                try {
                    const r = await fetch(cfg.photoUrl, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
                    const j = await r.json().catch(() => ({}));
                    if (!r.ok) { throw new Error(j.errors?.photo?.[0] ?? j.message ?? 'Gagal mengunggah.'); }
                    slot.token = j.token;
                    slot.state = 'done';
                } catch (e) {
                    slot.state = 'error';
                    slot.error = e.message || 'Gagal mengunggah. Periksa koneksi.';
                }
            }
            if (this.$refs.file) { this.$refs.file.value = ''; }
        },

        remove(i) {
            const [p] = this.photos.splice(i, 1);
            if (p?.url) { URL.revokeObjectURL(p.url); }
        },

        /** Geser urutan foto; foto pertama menjadi sampul postingan. */
        move(i, dir) {
            const j = i + dir;
            if (j < 0 || j >= this.photos.length) { return; }
            [this.photos[i], this.photos[j]] = [this.photos[j], this.photos[i]];
        },

        insertTag(tag) {
            if (this.body.includes(tag)) { return; }
            this.body = (this.body.trimEnd() + ' ' + tag + ' ').trimStart().slice(0, this.maxBody);
            this.$nextTick(() => this.$refs.body?.focus());
        },

        search() {
            clearTimeout(this.searchTimer);
            const q = this.query.trim();
            if (q.length < 2) { this.results = []; return; }
            this.searchTimer = setTimeout(async () => {
                this.searching = true;
                try {
                    const r = await fetch(cfg.placesUrl + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
                    this.results = (await r.json()).places ?? [];
                } catch {
                    this.results = [];
                }
                this.searching = false;
            }, 250);
        },

        pickPlace(p) {
            this.place = p;
            this.category = p.category;
            this.query = '';
            this.results = [];
        },

        clearPlace() { this.place = null; },

        submit(event) {
            this.error = '';
            if (this.uploading) { this.error = 'Tunggu hingga semua foto selesai diunggah.'; }
            else if (this.body.trim().length < 3) { this.error = 'Tulis ulasan Anda minimal 3 karakter.'; }
            else if (!this.place && !this.category) { this.error = 'Pilih kategori postingan, atau tautkan tempat.'; }
            if (this.error) {
                event.preventDefault();
                toast(this.error, 'error');
                return;
            }
            this.submitting = true;
        },
    };
}

/** Satu jendela laporan untuk seluruh halaman; dibuka lewat event "open-report" dengan URL dan komentar (opsional). */
export function reportDialog() {
    return {
        open: false,
        url: '',
        commentId: null,
        label: '',
        owner: false,
        reason: '',
        note: '',
        sending: false,

        show(detail) {
            Object.assign(this, { url: detail.url, commentId: detail.commentId ?? null, label: detail.label ?? 'postingan ini', owner: Boolean(detail.owner), reason: '', note: '', open: true });
            this.$nextTick(() => this.$refs.dialog?.focus());
        },

        async send() {
            if (!this.reason) { toast('Pilih alasan laporan.', 'error'); return; }
            if (this.owner && this.note.trim().length < 10) { toast('Jelaskan kepada Admin minimal 10 karakter.', 'error'); return; }
            if (this.reason === 'OTHER' && !this.note.trim()) { toast('Jelaskan alasan Anda pada kolom catatan.', 'error'); return; }
            this.sending = true;
            try {
                const j = await postJson(this.url, { reason: this.reason, note: this.note, comment_id: this.commentId });
                this.open = false;
                toast(j.message);
                if (this.owner) { setTimeout(() => window.location.reload(), 1400); }
            } catch (e) {
                toast(e.message, 'error');
            }
            this.sending = false;
        },
    };
}
