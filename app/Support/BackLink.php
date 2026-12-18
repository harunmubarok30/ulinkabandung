<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Tujuan tombol "Kembali" di setiap halaman (kecuali Beranda).
 *
 * Aturannya:
 * 1. Kembali ke halaman sebelumnya di situs ini (header Referer, lalu URL sebelumnya di sesi), lengkap dengan filternya.
 * 2. Halaman formulir/aksi (tulis, usulkan, ubah, masuk, daftar) dilewati: setelah aksi, Kembali menuju menu sebelum aksi.
 * 3. Tidak bolak-balik: A → B lalu Kembali ke A membuat Kembali di A menuju tujuan A semula, bukan B lagi.
 * 4. Muat ulang atau kembali ke halaman yang sama setelah aksi memakai tujuan yang sudah diingat.
 * 5. Tanpa riwayat (tautan langsung/tab baru): halaman induk yang masuk akal.
 */
class BackLink
{
    private const SESSION_KEY = 'back_links';

    private const MAX_REMEMBERED = 40;

    /** Halaman formulir/aksi yang dilewati sebagai tujuan kembali. */
    private const PASS_THROUGH = ['login', 'register', 'password.*', 'two-factor.*', '*.create', '*.edit', 'queue.reports.fix'];

    /** Rute yang bukan halaman (JSON, berkas, alihan) dan tidak pernah menjadi tujuan kembali. */
    private const NOT_PAGES = [
        'search.preview', 'map.points', 'map.place', 'submissions.duplicates', 'posts.places', 'media',
        'queue.evidence', 'auth.google', 'auth.google.callback', 'verification.verify',
    ];

    /** URL tujuan tombol Kembali untuk permintaan ini, atau null bila halaman tidak memerlukannya (Beranda). */
    public static function for(Request $request): ?string
    {
        $route = $request->route();
        if (! $route instanceof Route || ! $request->isMethod('GET') || $route->getName() === 'home' || ! $request->hasSession()) {
            return null;
        }

        $current = $request->path();
        $remembered = $request->session()->get(self::SESSION_KEY, []);

        $target = self::fromPrevious($request, $remembered);
        if ($target === null || self::pathOf($target) === $current) {
            $target = $remembered[$current] ?? null;
        }
        if ($target === null || self::pathOf($target) === $current) {
            $target = self::fallback($request, $route);
        }

        unset($remembered[$current]);
        $remembered[$current] = $target;
        $request->session()->put(self::SESSION_KEY, array_slice($remembered, -self::MAX_REMEMBERED, null, true));

        return $target;
    }

    /**
     * @param  array<string, string>  $remembered
     */
    private static function fromPrevious(Request $request, array $remembered): ?string
    {
        // Datang dari situs lain (mis. Google): riwayat lama di sesi tidak relevan. Tanpa Referer: pakai halaman terakhir di sesi.
        $referer = $request->headers->get('referer');
        $previous = self::sameSite($referer ?? $request->session()->previousUrl(), $request);
        if ($previous === null) {
            return null;
        }

        $current = $request->path();
        $previousPath = self::pathOf($previous);
        $previousRoute = self::routeName($previous);
        if ($previousPath === $current || $previousRoute === null || in_array($previousRoute, self::NOT_PAGES, true)) {
            return null;
        }

        // Kembali dari halaman yang dibuka dari sini: pakai tujuan halaman ini yang semula.
        if (isset($remembered[$previousPath]) && self::pathOf($remembered[$previousPath]) === $current) {
            return $remembered[$current] ?? null;
        }

        if (Str::is(self::PASS_THROUGH, $previousRoute)) {
            return $remembered[$previousPath] ?? null;
        }

        return $previous;
    }

    private static function fallback(Request $request, Route $route): string
    {
        $name = (string) $route->getName();
        $isAdmin = (bool) $request->user()?->isAdmin();

        return match (true) {
            $name === 'places.show' => route('search'),
            $name === 'places.reviews' => route('places.show', $route->parameter('place')),
            in_array($name, ['posts.show', 'posts.create'], true) => route('posts.index'),
            $name === 'collections.show' => route('favorites.index', ['tab' => 'koleksi']),
            $name === 'submissions.sent' => route('submissions.index'),
            Str::is(['password.*', 'two-factor.*'], $name) => route('login'),
            $name === 'account.security' => route('account.show'),
            $name === 'owner.places.edit' => route('owner.dashboard'),
            $name === 'queue.reports.fix' => route('queue.index'),
            Str::is(['admin.*.create', 'admin.*.edit'], $name) => route(Str::beforeLast($name, '.').'.index'),
            $name === 'admin.dashboard' => route('home'),
            $name === 'moderation.index' => $isAdmin ? route('admin.dashboard') : route('owner.dashboard'),
            Str::is(['admin.*', 'queue.*', 'posts.moderation.*'], $name) => route('admin.dashboard'),
            default => route('home'),
        };
    }

    private static function sameSite(?string $url, Request $request): ?string
    {
        if ($url === null || $url === '' || parse_url($url, PHP_URL_HOST) === null) {
            return null;
        }
        $port = parse_url($url, PHP_URL_PORT);
        $host = parse_url($url, PHP_URL_HOST).($port ? ':'.$port : '');

        return $host === $request->getHttpHost() ? $url : null;
    }

    private static function routeName(string $url): ?string
    {
        try {
            return app('router')->getRoutes()->match(Request::create($url, 'GET'))->getName();
        } catch (HttpException) {
            return null;
        }
    }

    private static function pathOf(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return $path === '' ? '/' : $path;
    }
}
