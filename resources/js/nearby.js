import { showLoader } from './loader';

/**
 * Halaman "Terdekat": meminta izin lokasi peramban, lalu memuat ulang halaman dengan lat/lng di alamat
 * supaya server mengurutkan tempat dari yang terdekat. Izin ditolak atau tidak tersedia ditampilkan
 * sebagai pesan yang menjelaskan cara memperbaikinya; tidak ada tempat yang ditampilkan tanpa lokasi.
 *
 * state: idle | asking | denied | timeout | unavailable | unsupported | insecure
 */
export function nearMe(cfg) {
    return {
        state: 'idle',
        hasLocation: cfg.hasLocation,

        async init() {
            if (!window.isSecureContext) { this.state = 'insecure'; return; }
            if (!('geolocation' in navigator)) { this.state = 'unsupported'; return; }
            if (this.hasLocation || !navigator.permissions?.query) { return; }
            try {
                const status = await navigator.permissions.query({ name: 'geolocation' });
                if (status.state === 'granted') { this.locate(); }
                else if (status.state === 'denied') { this.state = 'denied'; }
                // Pengguna mengubah izin lewat pengaturan peramban tanpa memuat ulang halaman.
                status.onchange = () => { if (status.state === 'granted' && this.state !== 'asking') { this.locate(); } };
            } catch { /* peramban tanpa Permissions API: tunggu klik tombol */ }
        },

        locate() {
            if (this.state === 'insecure' || this.state === 'unsupported') { return; }
            this.state = 'asking';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    const url = new URL(cfg.url, window.location.origin);
                    for (const [k, v] of Object.entries(cfg.params ?? {})) { url.searchParams.set(k, v); }
                    url.searchParams.set('lat', pos.coords.latitude.toFixed(5));
                    url.searchParams.set('lng', pos.coords.longitude.toFixed(5));
                    showLoader();
                    window.location.assign(url);
                },
                (err) => { this.state = err.code === 1 ? 'denied' : (err.code === 3 ? 'timeout' : 'unavailable'); },
                { enableHighAccuracy: false, timeout: 12000, maximumAge: 60000 },
            );
        },
    };
}
