<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/**
 * Verifikasi dua langkah (MFA) dengan kode 6 digit dari aplikasi authenticator (TOTP, RFC 6238) dan kode cadangan sekali pakai.
 * Kode TOTP diterima dengan toleransi satu langkah waktu (±30 detik) dan tidak bisa dipakai ulang.
 */
class TwoFactorService
{
    public const RECOVERY_CODE_COUNT = 8;

    private const WINDOW = 1;

    public function __construct(private Google2FA $google2fa, private AuditLogger $audit) {}

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** Gambar QR (data URI SVG) berisi alamat otpauth:// untuk dipindai aplikasi authenticator. */
    public function qrDataUri(User $user, string $secret): string
    {
        $uri = $this->google2fa->getQRCodeUrl('UlinKaBandung', (string) $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($uri);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * Mengaktifkan MFA bila kode pertama dari aplikasi benar.
     *
     * @return list<string>|null kode cadangan baru (tampilkan sekali), atau null bila kode salah
     */
    public function enable(User $user, string $secret, string $code): ?array
    {
        $step = $this->acceptedStep($secret, $code, null);
        if ($step === null) {
            return null;
        }

        return DB::transaction(function () use ($user, $secret, $step): array {
            $user->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_confirmed_at' => now(),
                'two_factor_last_step' => $step,
            ])->save();

            $codes = $this->replaceRecoveryCodes($user);
            $this->audit->log('user.two_factor_enabled', $user, [], $user);

            return $codes;
        });
    }

    /** Kode dari aplikasi authenticator saat login. Baris pengguna dikunci agar kode yang sama tidak lolos dua kali bersamaan. */
    public function verifyCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $fresh = User::lockForUpdate()->find($user->getKey());
            if ($fresh === null || ! $fresh->hasTwoFactorEnabled()) {
                return false;
            }

            $step = $this->acceptedStep($fresh->two_factor_secret, $code, $fresh->two_factor_last_step);
            if ($step === null) {
                return false;
            }

            $fresh->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        });
    }

    /** Kode cadangan: sekali pakai. Mengembalikan true bila kode cocok dan belum pernah dipakai. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $normalized = $this->normalizeRecoveryCode($code);
        if (strlen($normalized) !== 12) {
            return false;
        }

        return DB::transaction(function () use ($user, $normalized): bool {
            $used = $user->recoveryCodes()
                ->where('code_hash', hash('sha256', $normalized))
                ->whereNull('used_at')
                ->update(['used_at' => now()]) === 1;

            if ($used) {
                $this->audit->log('user.two_factor_recovery_used', $user, ['remaining' => $this->remainingRecoveryCodes($user)], $user);
            }

            return $used;
        });
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return $user->recoveryCodes()->whereNull('used_at')->count();
    }

    /** @return list<string> kode cadangan baru; yang lama tidak berlaku lagi */
    public function regenerateRecoveryCodes(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            $codes = $this->replaceRecoveryCodes($user);
            $this->audit->log('user.two_factor_recovery_regenerated', $user, [], $user);

            return $codes;
        });
    }

    /** Mematikan MFA: oleh pemilik akun sendiri, atau oleh Admin / perintah server bila ponsel dan kode cadangan hilang. */
    public function disable(User $user, ?User $by): void
    {
        DB::transaction(function () use ($user, $by): void {
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_step' => null,
            ])->save();
            $user->recoveryCodes()->delete();

            $this->audit->log('user.two_factor_disabled', $user, ['by_other' => $by !== null && ! $by->is($user)], $by);
        });
    }

    /** @return list<string> */
    private function replaceRecoveryCodes(User $user): array
    {
        $user->recoveryCodes()->delete();

        $codes = [];
        while (count($codes) < self::RECOVERY_CODE_COUNT) {
            $raw = bin2hex(random_bytes(6));
            $codes[$raw] = implode('-', str_split($raw, 4));
        }

        $user->recoveryCodes()->createMany(array_map(
            fn (string $raw): array => ['code_hash' => hash('sha256', $raw)],
            array_keys($codes),
        ));

        return array_values($codes);
    }

    private function normalizeRecoveryCode(string $code): string
    {
        return (string) preg_replace('/[^0-9a-f]/', '', strtolower($code));
    }

    /** Langkah waktu TOTP yang cocok dan lebih baru dari $lastStep, atau null bila kode salah atau sudah pernah dipakai. */
    private function acceptedStep(string $secret, string $code, ?int $lastStep): ?int
    {
        $code = (string) preg_replace('/\s+/', '', $code);
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }

        $step = $this->google2fa->verifyKeyNewer($secret, $code, $lastStep ?? 0, self::WINDOW);

        return is_int($step) ? $step : null;
    }
}
