<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminAuditLogController;
use App\Http\Controllers\Admin\AdminCategoryController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminDistrictController;
use App\Http\Controllers\Admin\AdminFacilityController;
use App\Http\Controllers\Admin\AdminPlaceController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\PasswordAuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\NearbyPlaceController;
use App\Http\Controllers\OwnerDashboardController;
use App\Http\Controllers\OwnerPlaceController;
use App\Http\Controllers\OwnerReviewReportController;
use App\Http\Controllers\PhotoUploadController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\PlaceMapController;
use App\Http\Controllers\PlacePhotoController;
use App\Http\Controllers\PlaceQueueController;
use App\Http\Controllers\PlaceReportController;
use App\Http\Controllers\PlaceSearchController;
use App\Http\Controllers\PlaceSubmissionController;
use App\Http\Controllers\PostCommentController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostModerationController;
use App\Http\Controllers\PostReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewReportController;
use App\Http\Controllers\TwoFactorSettingsController;
use Illuminate\Support\Facades\Route;

/*
| Peta rute mengikuti Perancangan 3.12 (Rute HTTP & Perintah Artisan).
| role:OWNER meloloskan Pemilik Tempat dan ADMIN; role:ADMIN hanya ADMIN.
*/

// FC-2 · cari & filter (beranda dan hasil memakai controller yang sama)
Route::get('/', [PlaceSearchController::class, 'index'])->name('home');
Route::get('/cari', [PlaceSearchController::class, 'index'])->middleware('throttle:60,1,search')->name('search');
Route::get('/cari/pratinjau', [PlaceSearchController::class, 'preview'])->middleware('throttle:120,1,search-preview')->name('search.preview');
Route::view('/bantuan', 'help')->name('help');
Route::view('/privasi', 'legal.privacy')->name('privacy');
Route::view('/syarat', 'legal.terms')->name('terms');

// Terdekat (Near Me): butuh izin lokasi peramban; koordinat dikirim lewat query dan tidak disimpan
Route::view('/jelajah', 'places.explore')->name('explore');
Route::get('/terdekat', NearbyPlaceController::class)->middleware('throttle:60,1,nearby')->name('nearby');

// Titik sebaran tempat untuk peta beranda (hanya tempat ACTIVE; di-cache)
Route::get('/peta/titik', PlaceMapController::class)->middleware('throttle:30,1,map.points')->name('map.points');
Route::get('/peta/tempat/{place:slug}', [PlaceMapController::class, 'summary'])->middleware('throttle:120,1,map.place')->name('map.place');

// FC-3 · detail tempat
Route::get('/tempat/{place:slug}', [PlaceController::class, 'show'])->name('places.show');
Route::get('/tempat/{place:slug}/review', [PlaceController::class, 'reviews'])->name('places.reviews');

// Kabar Wargi · linimasa dan detail postingan terbuka untuk tamu (baca saja); aksi lain wajib masuk.
Route::get('/kabar', [PostController::class, 'index'])->name('posts.index');
Route::get('/kabar/{post:public_id}', [PostController::class, 'show'])->whereUuid('post')->name('posts.show');

// Berkas foto (disk bisa lokal atau S3; tanpa symlink storage:link)
Route::get('/media/{path}', [MediaController::class, 'show'])->where('path', '.*')->name('media');

// FC-6 · login Google. Tanpa middleware guest karena rute yang sama dipakai login ulang sebelum hapus akun.
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
// Login & daftar dengan email + kata sandi (selain Google). Tanpa middleware guest agar login ulang sebelum hapus akun tetap bisa.
Route::get('/masuk', [PasswordAuthController::class, 'showLogin'])->name('login');
Route::post('/masuk', [PasswordAuthController::class, 'login'])->middleware('throttle:10,1,login.store')->name('login.store');
Route::get('/daftar', [PasswordAuthController::class, 'showRegister'])->name('register');
Route::post('/daftar', [PasswordAuthController::class, 'register'])->middleware('throttle:10,60,register.store')->name('register.store');
// Verifikasi email: tautan bertanda tangan dari email (tanpa login) dan kirim ulang.
Route::get('/email/verifikasi/{id}/{hash}', [PasswordAuthController::class, 'verifyEmail'])->whereNumber('id')->middleware(['signed', 'throttle:10,1,verification.verify'])->name('verification.verify');
Route::post('/email/verifikasi/kirim-ulang', [PasswordAuthController::class, 'resendVerification'])->middleware('throttle:5,10,verification.send')->name('verification.send');
// Lupa kata sandi: minta tautan lewat email, lalu atur ulang (tautan berlaku 60 menit, sekali pakai).
Route::get('/lupa-kata-sandi', [PasswordResetController::class, 'create'])->name('password.request');
Route::post('/lupa-kata-sandi', [PasswordResetController::class, 'store'])->middleware('throttle:5,10,password.email')->name('password.email');
Route::get('/atur-ulang-kata-sandi/{token}', [PasswordResetController::class, 'edit'])->where('token', '[A-Za-z0-9]{20,128}')->name('password.reset');
Route::post('/atur-ulang-kata-sandi', [PasswordResetController::class, 'update'])->middleware('throttle:10,10,password.update')->name('password.update');
// Langkah kedua login bagi akun ber-MFA: kode authenticator atau kode cadangan.
Route::get('/masuk/verifikasi', [TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
Route::post('/masuk/verifikasi', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:10,1,two-factor.verify')->name('two-factor.verify');
Route::post('/keluar', [GoogleAuthController::class, 'logout'])->middleware('auth')->name('logout');

// two_factor: Admin dan Pemilik Tempat ber-kata sandi diarahkan memasang MFA lebih dulu.
Route::middleware(['auth', 'two_factor'])->group(function () {
    // FC-5 · FC-4 · review
    Route::post('/foto', [PhotoUploadController::class, 'store'])->middleware('throttle:20,1,photos.store')->name('photos.store');
    Route::post('/tempat/{place:slug}/review', [ReviewController::class, 'store'])->name('reviews.store');
    Route::put('/review/{review:public_id}', [ReviewController::class, 'update'])->name('reviews.update');
    Route::post('/review/{review:public_id}/membantu', [ReviewController::class, 'markHelpful'])->middleware('throttle:60,1,reviews.helpful')->name('reviews.helpful');
    Route::post('/review/{review:public_id}/laporan', [ReviewReportController::class, 'store'])->middleware('throttle:10,60,reviews.report')->name('reviews.report');

    // FC-3D · favorit & laporan info tempat
    Route::get('/favorit', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::post('/tempat/{place:slug}/favorit', [FavoriteController::class, 'toggle'])->name('favorites.toggle');
    Route::post('/koleksi', [CollectionController::class, 'store'])->middleware('throttle:30,1,collections.store')->name('collections.store');
    Route::get('/koleksi/{collection}', [CollectionController::class, 'show'])->name('collections.show');
    Route::put('/koleksi/{collection}', [CollectionController::class, 'update'])->name('collections.update');
    Route::delete('/koleksi/{collection}', [CollectionController::class, 'destroy'])->name('collections.destroy');
    Route::post('/koleksi/{collection}/tempat/{place:slug}', [CollectionController::class, 'addPlace'])->withoutScopedBindings()->name('collections.places.add');
    Route::delete('/koleksi/{collection}/tempat/{place:slug}', [CollectionController::class, 'removePlace'])->withoutScopedBindings()->name('collections.places.remove');
    Route::post('/tempat/{place:slug}/laporan-info', [PlaceReportController::class, 'store'])->middleware('throttle:10,60,place-reports.store')->name('place-reports.store');

    // Kabar Wargi · tulis, hapus, suka, komentar, dan laporan
    Route::get('/kabar/tulis', [PostController::class, 'create'])->name('posts.create');
    Route::get('/kabar/cari-tempat', [PostController::class, 'places'])->middleware('throttle:60,1,posts.places')->name('posts.places');
    Route::post('/kabar', [PostController::class, 'store'])->middleware('throttle:10,60,posts.store')->name('posts.store');
    Route::delete('/kabar/{post:public_id}', [PostController::class, 'destroy'])->whereUuid('post')->name('posts.destroy');
    Route::post('/kabar/{post:public_id}/suka', [PostController::class, 'like'])->whereUuid('post')->middleware('throttle:120,1,posts.like')->name('posts.like');
    Route::post('/kabar/{post:public_id}/komentar', [PostCommentController::class, 'store'])->whereUuid('post')->middleware('throttle:20,1,posts.comments')->name('posts.comments.store');
    Route::delete('/kabar/komentar/{comment}', [PostCommentController::class, 'destroy'])->whereNumber('comment')->name('posts.comments.destroy');
    Route::post('/kabar/{post:public_id}/laporan', [PostReportController::class, 'store'])->whereUuid('post')->middleware('throttle:10,60,posts.report')->name('posts.report');

    // FC-9 · usulan tempat baru
    Route::get('/usulkan', [PlaceSubmissionController::class, 'create'])->name('submissions.create');
    Route::get('/usulkan/cek-duplikat', [PlaceSubmissionController::class, 'duplicates'])->middleware('throttle:30,1,submissions.duplicates')->name('submissions.duplicates');
    Route::post('/usulkan', [PlaceSubmissionController::class, 'store'])->middleware('throttle:5,60,submissions.store')->name('submissions.store');
    Route::get('/usulan-saya', [PlaceSubmissionController::class, 'index'])->name('submissions.index');
    Route::get('/usulan-saya/{submission}/terkirim', [PlaceSubmissionController::class, 'sent'])->name('submissions.sent');

    // FC-8 · pemilik tempat
    Route::get('/pemilik/tempat/{place:slug}', [OwnerPlaceController::class, 'edit'])->name('owner.places.edit');
    Route::put('/pemilik/tempat/{place:slug}', [OwnerPlaceController::class, 'update'])->name('owner.places.update');
    Route::post('/pemilik/tempat/{place:slug}/klaim', [OwnerPlaceController::class, 'claim'])->name('owner.places.claim');

    // Foto resmi tempat (sampul + galeri): pemilik terverifikasi atau Admin (PlacePolicy::managePhotos)
    Route::post('/tempat/{place:slug}/foto-resmi', [PlacePhotoController::class, 'store'])->middleware('throttle:20,1,place.photos')->name('place-photos.store');
    Route::post('/tempat/{place:slug}/foto-resmi/{photo}/sampul', [PlacePhotoController::class, 'cover'])->name('place-photos.cover');
    Route::delete('/tempat/{place:slug}/foto-resmi/{photo}', [PlacePhotoController::class, 'destroy'])->name('place-photos.destroy');

    // FC-13 · akun
    Route::get('/akun', [AccountController::class, 'show'])->name('account.show');
    Route::put('/akun/password', [AccountController::class, 'updatePassword'])->middleware('throttle:10,1,account.password')->name('account.password');
    Route::delete('/akun', [AccountController::class, 'destroy'])->middleware('recent.login')->name('account.destroy');
    Route::get('/akun/keamanan', [TwoFactorSettingsController::class, 'show'])->name('account.security');
    Route::post('/akun/keamanan', [TwoFactorSettingsController::class, 'store'])->middleware('throttle:10,1,account.security')->name('account.security.store');
    Route::post('/akun/keamanan/kode-cadangan', [TwoFactorSettingsController::class, 'regenerate'])->middleware('throttle:10,1,account.security')->name('account.security.recovery');
    Route::delete('/akun/keamanan', [TwoFactorSettingsController::class, 'destroy'])->middleware('throttle:10,1,account.security')->name('account.security.destroy');

    // Pemilik Tempat: pantau review tempat sendiri dan putus laporan review di tempat itu. Admin melihat semuanya.
    Route::middleware('role:OWNER')->group(function () {
        Route::get('/pemilik', OwnerDashboardController::class)->name('owner.dashboard');
        Route::post('/pemilik/review/{review:public_id}/laporkan', OwnerReviewReportController::class)->middleware('throttle:20,60,owner.reviews.report')->name('owner.reviews.report');
        Route::post('/pemilik/kabar/{post:public_id}/laporkan', [PostReportController::class, 'owner'])->whereUuid('post')->middleware('throttle:20,60,owner.posts.report')->name('owner.posts.report');
        Route::get('/moderasi', [ModerationController::class, 'index'])->name('moderation.index');
        Route::post('/moderasi/kasus/{moderationCase}/keputusan', [ModerationController::class, 'resolve'])->name('moderation.resolve');
    });

    // FC-10B · FC-10C · antrean tempat: usulan tempat baru, laporan info, dan klaim hanya diputus ADMIN
    Route::middleware('role:ADMIN')->prefix('moderasi')->group(function () {
        Route::get('/tempat', [PlaceQueueController::class, 'index'])->name('queue.index');
        Route::post('/usulan/{submission}/keputusan', [PlaceQueueController::class, 'decideSubmission'])->name('queue.submissions.decide');
        Route::post('/laporan-info/{report}/keputusan', [PlaceQueueController::class, 'resolveReport'])->name('queue.reports.resolve');
        Route::get('/laporan-info/{report}/perbaiki', [PlaceQueueController::class, 'editFix'])->name('queue.reports.fix');
        Route::put('/laporan-info/{report}/perbaiki', [PlaceQueueController::class, 'fixReport'])->name('queue.reports.fix.update');
        Route::post('/klaim/{ownership}/keputusan', [PlaceQueueController::class, 'verifyClaim'])->name('queue.claims.verify');
        Route::get('/bukti/{kind}/{id}', [PlaceQueueController::class, 'evidence'])->name('queue.evidence');

        // Kabar Wargi · laporan postingan/komentar diputus Admin; tulisan tersembunyi bisa ditayangkan kembali.
        Route::get('/kabar', [PostModerationController::class, 'index'])->name('posts.moderation.index');
        Route::post('/kabar/laporan/{report}/keputusan', [PostModerationController::class, 'resolve'])->whereNumber('report')->name('posts.moderation.resolve');
        Route::post('/kabar/{post:public_id}/sembunyikan', [PostModerationController::class, 'hide'])->whereUuid('post')->name('posts.moderation.hide');
        Route::post('/kabar/{post:public_id}/tayangkan', [PostModerationController::class, 'restore'])->whereUuid('post')->name('posts.moderation.restore');
        Route::post('/kabar/komentar/{comment}/sembunyikan', [PostModerationController::class, 'hideComment'])->whereNumber('comment')->name('posts.moderation.comments.hide');
        Route::post('/kabar/komentar/{comment}/tayangkan', [PostModerationController::class, 'restoreComment'])->whereNumber('comment')->name('posts.moderation.comments.restore');
    });

    // FC-12A · FC-12B · admin. /admin/tempat/baru didaftarkan sebelum /admin/tempat/{slug}.
    Route::middleware('role:ADMIN')->prefix('admin')->group(function () {
        Route::get('/', AdminDashboardController::class)->name('admin.dashboard');
        Route::get('/audit-log', [AdminAuditLogController::class, 'index'])->name('admin.audit.index');

        // Data master: kode kategori/fasilitas hanya diisi saat tambah.
        Route::resource('kategori', AdminCategoryController::class)->except('show')->parameters(['kategori' => 'category'])->names('admin.categories');
        Route::resource('kecamatan', AdminDistrictController::class)->except('show')->parameters(['kecamatan' => 'district'])->names('admin.districts');
        Route::resource('fasilitas', AdminFacilityController::class)->except('show')->parameters(['fasilitas' => 'facility'])->names('admin.facilities');

        Route::get('/tempat', [AdminPlaceController::class, 'index'])->name('admin.places.index');
        Route::get('/tempat/baru', [AdminPlaceController::class, 'create'])->name('admin.places.create');
        Route::post('/tempat', [AdminPlaceController::class, 'store'])->name('admin.places.store');
        Route::get('/tempat/{place:slug}', [AdminPlaceController::class, 'edit'])->name('admin.places.edit');
        Route::put('/tempat/{place:slug}', [AdminPlaceController::class, 'update'])->name('admin.places.update');
        Route::post('/tempat/{place:slug}/status', [AdminPlaceController::class, 'changeStatus'])->name('admin.places.status');
        Route::delete('/tempat/{place:slug}', [AdminPlaceController::class, 'destroy'])->name('admin.places.destroy');
        Route::get('/pengguna', [AdminUserController::class, 'index'])->name('admin.users.index');
        Route::get('/pengguna/baru', [AdminUserController::class, 'create'])->name('admin.users.create');
        Route::post('/pengguna', [AdminUserController::class, 'store'])->name('admin.users.store');
        Route::delete('/pengguna/{user}', [AdminUserController::class, 'destroy'])->name('admin.users.destroy');
        Route::post('/pengguna/{user}/peran', [AdminUserController::class, 'changeRole'])->name('admin.users.role');
        Route::post('/pengguna/{user}/mfa-reset', [AdminUserController::class, 'resetTwoFactor'])->name('admin.users.two-factor');
        Route::post('/pengguna/{user}/tautan-atur-ulang', [AdminUserController::class, 'createPasswordResetLink'])->middleware('throttle:20,10,admin.users.password-link')->name('admin.users.password-link');
    });
});
