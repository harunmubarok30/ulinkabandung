<?php

namespace App\Providers;

use App\Models\ModerationCase;
use App\Models\Place;
use App\Models\PlaceOwnership;
use App\Models\PlaceReport;
use App\Models\PlaceSubmission;
use App\Models\Review;
use App\Models\User;
use App\Policies\ModerationCasePolicy;
use App\Policies\PlacePolicy;
use App\Policies\PlaceSubmissionPolicy;
use App\Policies\ReviewPolicy;
use App\Policies\UserPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->hardenProduction();

        // Aturan kata sandi baku untuk seluruh aplikasi (daftar, ganti, dan buat akun oleh Admin):
        // minimal 10 karakter, huruf besar + kecil, angka, dan simbol. Panjang diutamakan (OWASP/NIST).
        Password::defaults(fn () => Password::min(10)->mixedCase()->numbers()->symbols());

        // Tautan atur ulang kata sandi selalu dibentuk dari APP_URL, bukan Host permintaan, agar penyerang tidak bisa
        // memalsukan Host dan menerima token korban di domainnya sendiri (password reset poisoning).
        ResetPassword::toMailUsing(fn (object $notifiable, string $token) => (new MailMessage)
            ->subject('Atur ulang kata sandi UlinKaBandung')
            ->greeting('Halo '.$notifiable->name.'!')
            ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda.')
            ->action('Atur ulang kata sandi', rtrim((string) config('app.url'), '/').route('password.reset', ['token' => $token, 'email' => $notifiable->getEmailForPasswordReset()], false))
            ->line('Tautan berlaku '.config('auth.passwords.users.expire', 60).' menit dan hanya bisa dipakai sekali.')
            ->line('Jika Anda tidak meminta ini, abaikan email ini. Kata sandi Anda tidak berubah.')
            ->salutation('Salam, UlinKaBandung'));

        VerifyEmail::toMailUsing(fn (object $notifiable, string $url) => (new MailMessage)
            ->subject('Verifikasi email UlinKaBandung')
            ->greeting('Halo '.$notifiable->name.'!')
            ->line('Terima kasih sudah mendaftar. Tekan tombol di bawah untuk memastikan email ini milik Anda.')
            ->action('Verifikasi email', $url)
            ->line('Tautan berlaku '.config('auth.verification.expire', 60).' menit. Jika Anda tidak mendaftar, abaikan email ini.')
            ->salutation('Salam, UlinKaBandung'));

        Gate::policy(Review::class, ReviewPolicy::class);
        Gate::policy(ModerationCase::class, ModerationCasePolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(PlaceSubmission::class, PlaceSubmissionPolicy::class);

        // Perancangan 3.11: PlacePolicy memuat manage/claim/report (Place) serta decideReport dan verifyClaim,
        // yang bekerja pada PlaceReport dan PlaceOwnership; Laravel tidak menemukannya sendiri karena nama berbeda.
        Gate::policy(Place::class, PlacePolicy::class);
        Gate::policy(PlaceReport::class, PlacePolicy::class);
        Gate::policy(PlaceOwnership::class, PlacePolicy::class);
    }

    /**
     * Jaring pengaman bila .env server keliru:
     * - Produksi tidak pernah menampilkan halaman debug (berisi konfigurasi dan kata sandi), walau APP_DEBUG=true.
     * - Perintah perusak basis data (migrate:fresh, db:wipe, migrate:reset) ditolak di produksi.
     * - Bila APP_URL https: semua tautan dipaksa https dan cookie sesi hanya dikirim lewat https.
     */
    private function hardenProduction(): void
    {
        if ($this->app->environment('production') && config('app.debug')) {
            config(['app.debug' => false]);
        }

        DB::prohibitDestructiveCommands($this->app->environment('production'));

        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
            if (config('session.secure') === null) {
                config(['session.secure' => true]);
            }
        }
    }
}
