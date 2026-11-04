<?php

namespace App\Services\Admin;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

final class AdminMfaService
{
    public function __construct(private readonly Google2FA $google2fa)
    {
    }

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey();
    }

    public function provisioningUri(User $user, string $secret): string
    {
        $label = rawurlencode('ExamPilot:'.$user->email);

        return 'otpauth://totp/'.$label.'?secret='.rawurlencode($secret)
            .'&issuer='.rawurlencode('ExamPilot').'&digits=6&period=30';
    }

    /**
     * @return array{codes: list<string>, hashes: list<string>, counter: int}
     */
    public function confirmEnrollment(User $user, string $secret, string $code): array
    {
        return DB::transaction(function () use ($user, $secret, $code): array {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($lockedUser->two_factor_enabled_at || $lockedUser->two_factor_secret) {
                return [];
            }

            $counter = $this->google2fa->verifyKeyNewer($secret, $code, 0, 1);
            if ($counter === false) {
                return [];
            }

            $codes = $this->generateRecoveryCodes();
            $lockedUser->forceFill([
                'two_factor_secret' => $secret,
                'two_factor_enabled_at' => now(),
                'two_factor_recovery_codes' => $codes['hashes'],
                'two_factor_last_used_counter' => $counter,
            ])->save();

            return ['codes' => $codes['codes'], 'hashes' => $codes['hashes'], 'counter' => $counter];
        });
    }

    public function verifyAndConsumeCode(User $user, string $code): string|false
    {
        return DB::transaction(function () use ($user, $code): string|false {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $secret = $lockedUser->two_factor_secret;

            if (! is_string($secret) || $secret === '') {
                return false;
            }

            if (preg_match('/^\d{6}$/', $code) === 1) {
                $counter = $this->google2fa->verifyKeyNewer(
                    $secret,
                    $code,
                    $lockedUser->two_factor_last_used_counter ?? 0,
                    1,
                );

                if ($counter === false) {
                    return false;
                }

                $lockedUser->forceFill(['two_factor_last_used_counter' => $counter])->save();

                return 'totp';
            }

            $normalizedCode = strtoupper(preg_replace('/[\s-]/', '', $code) ?? '');
            $codeHash = hash('sha256', $normalizedCode);
            $recoveryCodes = $lockedUser->two_factor_recovery_codes;

            if (! is_array($recoveryCodes)) {
                return false;
            }

            foreach ($recoveryCodes as $index => $recoveryCodeHash) {
                if (is_string($recoveryCodeHash) && hash_equals($recoveryCodeHash, $codeHash)) {
                    unset($recoveryCodes[$index]);
                    $lockedUser->forceFill([
                        'two_factor_secret' => null,
                        'two_factor_enabled_at' => null,
                        'two_factor_recovery_codes' => [],
                        'two_factor_last_used_counter' => null,
                    ])->save();

                    return 'recovery';
                }
            }

            return false;
        });
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->generateRecoveryCodes();

        DB::transaction(function () use ($user, $codes): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
            $lockedUser->forceFill(['two_factor_recovery_codes' => $codes['hashes']])->save();
        });

        return $codes['codes'];
    }

    /**
     * @return array{codes: list<string>, hashes: list<string>}
     */
    private function generateRecoveryCodes(): array
    {
        $codes = [];
        $hashes = [];

        for ($index = 0; $index < 10; $index++) {
            $value = strtoupper(bin2hex(random_bytes(8)));
            $codes[] = implode('-', str_split($value, 4));
            $hashes[] = hash('sha256', $value);
        }

        return ['codes' => $codes, 'hashes' => $hashes];
    }
}
