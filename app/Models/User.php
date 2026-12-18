<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Akun pengguna. Login Google (FC-6) atau email + kata sandi; `password` NULL berarti akun hanya-Google.
 * Tidak ada remember_token.
 * `role` sengaja tidak mass-assignable: hanya ADMIN yang boleh mengubahnya (FC-12B).
 * Kolom MFA (`two_factor_*`) juga tidak mass-assignable; hanya diubah lewat TwoFactorService.
 */
#[Fillable(['google_sub', 'email', 'name', 'avatar_url', 'last_login_at'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Sama dengan DEFAULT basis data, agar model baru sudah memuat role sebelum di-refresh. */
    protected $attributes = ['role' => 'USER'];

    /** @var list<string> */
    protected $hidden = ['password', 'two_factor_secret'];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'submissions_seen_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
        ];
    }

    /** Tabel users tidak punya kolom remember_token; string kosong mematikan fitur "ingat saya" di guard. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /**
     * Akun kata sandi yang emailnya belum terbukti milik pendaftar. Tidak pernah bisa masuk, jadi tidak punya data;
     * pendaftar berikutnya dengan email yang sama boleh menggantikannya (mencegah email "diduduki" orang lain).
     */
    public static function findUnverifiedPasswordAccount(string $email): ?self
    {
        return static::whereNull('anonymized_at')
            ->whereNull('email_verified_at')
            ->whereNull('google_sub')
            ->whereNotNull('password')
            ->whereRaw('lower(email) = ?', [mb_strtolower($email)])
            ->first();
    }

    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /** MFA aktif: login dengan kata sandi meminta kode dari aplikasi authenticator. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /**
     * Admin dan Pemilik Tempat yang bisa masuk dengan kata sandi wajib memasang MFA. Akun hanya-Google tidak, karena
     * verifikasi dua langkahnya dijalankan Google.
     */
    public function mustUseTwoFactor(): bool
    {
        return in_array($this->role, [UserRole::ADMIN, UserRole::OWNER], true) && $this->hasPassword();
    }

    /** @return HasMany<TwoFactorRecoveryCode, $this> */
    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(TwoFactorRecoveryCode::class);
    }

    /**
     * Satu-satunya Admin aktif. Aturan "tidak boleh meninjau milik sendiri" dilonggarkan baginya:
     * tanpa Admin lain, usulan, laporan, klaim, atau kasus miliknya tidak akan pernah bisa diputus siapa pun.
     * Begitu ada Admin kedua, aturan empat mata berlaku lagi.
     */
    public function isSoleReviewer(): bool
    {
        return $this->isAdmin()
            && ! static::whereNull('anonymized_at')
                ->where('role', UserRole::ADMIN->value)
                ->where('id', '!=', $this->id)
                ->exists();
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::ADMIN;
    }

    /** Pemilik Tempat: mengelola dan memantau review tempat yang klaimnya disetujui Admin. */
    /** Jumlah usulan yang sudah diputuskan Admin sejak pengguna terakhir membuka "Usulan saya" (pemberitahuan). */
    public function unseenSubmissionDecisions(): int
    {
        return $this->submissions()
            ->whereIn('status', ['APPROVED', 'REJECTED'])
            ->when($this->submissions_seen_at, fn ($q, $seen) => $q->where('reviewed_at', '>', $seen))
            ->count();
    }

    public function isPlaceOwner(): bool
    {
        return $this->role === UserRole::OWNER;
    }

    /** Akun yang sudah dihapus pemiliknya: baris tetap ada, identitas dikosongkan (FC-13). */
    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /** Tempat favorit (tabel asosiatif favorites; kolom created_at diisi DEFAULT basis data). */
    public function favoritePlaces(): BelongsToMany
    {
        return $this->belongsToMany(Place::class, 'favorites', 'user_id', 'place_id');
    }

    public function helpfulVotes(): HasMany
    {
        return $this->hasMany(HelpfulVote::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(PlaceSubmission::class, 'submitted_by');
    }

    public function ownerships(): HasMany
    {
        return $this->hasMany(PlaceOwnership::class);
    }

    public function placeReports(): HasMany
    {
        return $this->hasMany(PlaceReport::class, 'reporter_id');
    }

    public function reviewReports(): HasMany
    {
        return $this->hasMany(ReviewReport::class, 'reporter_id');
    }

    public function moderatedCases(): HasMany
    {
        return $this->hasMany(ModerationCase::class, 'moderator_id');
    }

    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }

    /** Postingan Kabar Wargi milik pengguna ini. */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function postComments(): HasMany
    {
        return $this->hasMany(PostComment::class);
    }

    /** Postingan yang disukai (tabel asosiatif post_likes). */
    public function likedPosts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_likes')->withPivot('created_at');
    }

    public function postReports(): HasMany
    {
        return $this->hasMany(PostReport::class, 'reporter_id');
    }
}
