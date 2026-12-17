{{--
    Kerangka halaman error. Sengaja berdiri sendiri: tanpa database, sesi, login, atau berkas Vite,
    supaya tetap tampil saat database mati (500) atau aplikasi sedang dirawat (503).
    Tidak pernah menampilkan pesan exception atau detail teknis.
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') &middot; UlinKaBandung</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('images/logo.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;
            font-family:Inter,ui-sans-serif,system-ui,-apple-system,'Segoe UI',sans-serif;background:#fff8f5;color:#1f1b17}
        main{width:100%;max-width:460px;text-align:center;background:#fff;border:1px solid rgba(221,193,179,.5);border-radius:24px;padding:32px 24px;box-shadow:0 1px 3px rgba(31,27,23,.06)}
        .logo{display:inline-flex;align-items:center;gap:8px;text-decoration:none;color:#1f1b17;font-weight:700;font-size:18px}
        .logo b{color:#b45309}
        .code{margin:24px 0 4px;font-size:56px;font-weight:800;line-height:1;color:#903f00;letter-spacing:-.02em}
        h1{margin:8px 0;font-size:22px}
        p{margin:0 auto;max-width:360px;font-size:15px;line-height:1.6;color:#564338}
        .actions{margin-top:24px;display:flex;flex-wrap:wrap;gap:10px;justify-content:center}
        .btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 20px;border-radius:999px;font-size:14px;font-weight:600;text-decoration:none;cursor:pointer;font-family:inherit}
        .primary{background:#903f00;color:#fff;border:0}
        .primary:hover{background:#763300}
        .ghost{background:#fff;color:#1f1b17;border:1px solid #ddc1b3}
        .ghost:hover{background:#fcf2eb}
        .btn:focus-visible{outline:3px solid #b45309;outline-offset:2px}
    </style>
</head>
<body>
    <main>
        <a href="{{ url('/') }}" class="logo"><img src="{{ asset('images/logo.svg') }}" alt="" width="40" height="40"><span>Ulin<b>KaBandung</b></span></a>
        <div class="code" aria-hidden="true">@yield('code')</div>
        <h1>@yield('heading')</h1>
        <p>@yield('message')</p>
        <div class="actions">
            @hasSection('primary')
                @yield('primary')
            @else
                <a href="{{ url('/') }}" class="btn primary">Ke Beranda</a>
            @endif
            <button type="button" class="btn ghost" id="kembali" hidden>Kembali</button>
        </div>
    </main>
    <script>
        (function () {
            var back = document.getElementById('kembali');
            if (window.history.length > 1) {
                back.hidden = false;
                back.addEventListener('click', function () { window.history.back(); });
            }
        })();
    </script>
</body>
</html>
