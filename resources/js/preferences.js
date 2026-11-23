/**
 * Pop-up "Pilih preferensi hari ini": pengguna memilih kategori, cocok untuk, dan kebutuhan penting, lalu langsung
 * melihat berapa tempat yang cocok (route search.preview, kriteria sama dengan halaman hasil) sebelum membuka hasilnya.
 * Preferensi yang diingat disimpan di perangkat ini saja (localStorage), tidak dikirim ke server.
 */
const PREF_KEY = 'ulin.pref';
const SKIP_KEY = 'ulin.pref.skip';
const AUTO_OPEN_DELAY_MS = 900;
const PREVIEW_DEBOUNCE_MS = 250;

const store = {
    get(key) { try { return JSON.parse(localStorage.getItem(key)); } catch { return null; } },
    set(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch { /* mode privat: abaikan */ } },
    remove(key) { try { localStorage.removeItem(key); } catch { /* abaikan */ } },
};

export function preferencePopup(cfg) {
    return {
        open: false,
        category: '',
        suitability: '',
        needs: [],
        openNow: false,
        remember: true,
        total: null,
        places: [],
        loading: false,
        failed: false,
        lastFocus: null,
        timer: null,
        controller: null,

        init() {
            const saved = store.get(PREF_KEY);
            if (saved) {
                this.category = saved.category ?? '';
                this.suitability = saved.suitability ?? '';
                this.needs = Array.isArray(saved.needs) ? saved.needs : [];
                this.openNow = Boolean(saved.openNow);
            }
            // Muncul sendiri hanya di beranda, sekali, untuk pengunjung yang belum memilih atau melewatinya.
            if (cfg.autoOpen && !saved && !store.get(SKIP_KEY)) {
                setTimeout(() => { if (!this.open) { this.show(); } }, AUTO_OPEN_DELAY_MS);
            }
            this.$watch('category', () => this.refresh());
            this.$watch('suitability', () => this.refresh());
            this.$watch('needs', () => this.refresh());
            this.$watch('openNow', () => this.refresh());
        },

        show() {
            this.lastFocus = document.activeElement;
            this.open = true;
            document.documentElement.classList.add('overflow-hidden');
            this.refresh();
            this.$nextTick(() => this.$refs.dialog?.focus());
        },

        close() {
            this.open = false;
            document.documentElement.classList.remove('overflow-hidden');
            this.lastFocus?.focus?.();
        },

        skip() {
            store.set(SKIP_KEY, Date.now());
            this.close();
        },

        pick(field, value) { this[field] = this[field] === value ? '' : value; },

        toggleNeed(value) {
            this.needs = this.needs.includes(value) ? this.needs.filter((n) => n !== value) : [...this.needs, value];
        },

        params() {
            const p = new URLSearchParams();
            if (this.category) { p.set('category', this.category); }
            if (this.suitability) { p.set('suitability', this.suitability); }
            if (this.openNow) { p.set('open_now', '1'); }
            for (const n of this.needs) { p.append('needs[]', n); }
            return p;
        },

        refresh() {
            if (!this.open) { return; }
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.load(), PREVIEW_DEBOUNCE_MS);
        },

        async load() {
            this.controller?.abort();
            this.controller = new AbortController();
            this.loading = true;
            this.failed = false;
            try {
                const r = await fetch(cfg.previewUrl + '?' + this.params().toString(), { headers: { Accept: 'application/json' }, signal: this.controller.signal });
                if (!r.ok) { throw new Error(String(r.status)); }
                const j = await r.json();
                this.total = j.total;
                this.places = j.places;
            } catch (e) {
                if (e.name === 'AbortError') { return; }
                this.failed = true;
                this.total = null;
                this.places = [];
            }
            this.loading = false;
        },

        apply() {
            if (this.remember) {
                store.set(PREF_KEY, { category: this.category, suitability: this.suitability, needs: this.needs, openNow: this.openNow, at: Date.now() });
            } else {
                store.remove(PREF_KEY);
            }
            store.remove(SKIP_KEY);
            const query = this.params().toString();
            window.location.href = cfg.searchUrl + (query ? '?' + query : '');
        },

        reset() {
            this.category = '';
            this.suitability = '';
            this.needs = [];
            this.openNow = false;
        },

        get countLabel() {
            if (this.failed) { return 'Jumlah belum bisa dihitung'; }
            if (this.total === null) { return 'Menghitung…'; }
            return new Intl.NumberFormat('id-ID').format(this.total) + ' tempat cocok';
        },
    };
}
