{{-- Layar pembuka beranda. Tersembunyi secara bawaan, sehingga tanpa JavaScript halaman langsung tampil. --}}
<div id="splash" class="splash" aria-hidden="true" hidden>
    <img src="{{ asset('images/logo.svg') }}" alt="" width="128" height="128" class="splash__logo">
    <p class="splash__name">Ulin<span>KaBandung</span></p>
</div>
{{-- Harus sebaris dan tepat setelah elemennya, agar beranda tidak sempat berkedip sebelum layar pembuka tampil. --}}
<script>
    (function () {
        var splash = document.getElementById('splash');
        var seen;
        try {
            seen = sessionStorage.getItem('splash');
            sessionStorage.setItem('splash', '1');
        } catch (error) {
            seen = '1';
        }
        // Sekali per kunjungan, dan tidak saat pindah dari halaman lain di situs ini.
        if (seen || document.referrer.indexOf(location.origin + '/') === 0 || matchMedia('(prefers-reduced-motion: reduce)').matches) {
            splash.remove();
            return;
        }
        var close = function () { splash.remove(); };
        splash.hidden = false;
        splash.addEventListener('click', close);
        splash.addEventListener('animationend', function (event) {
            if (event.animationName === 'splash-out') {
                close();
            }
        });
        // Jaring pengaman bila animasi tidak berjalan (mis. CSS gagal dimuat).
        setTimeout(close, 2500);
    })();
</script>
