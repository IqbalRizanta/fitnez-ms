<?php

namespace App\Features\Auth\Services\Otp;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OtpManager
{
    private const MAX_ATTEMPTS = 5;

    public function sendForUser(User $user, string $purpose, ?string $ip = null): string
    {
        return $this->store($user->email, $purpose, $ip, $user->id);
    }

    public function sendToEmail(string $email, string $purpose, ?string $ip = null): string
    {
        return $this->store($email, $purpose, $ip);
    }

    public function verify(string $email, string $otp, string $purpose, bool $consume = true): User
    {
        $email = strtolower(trim($email));
        $attemptsKey = "otp_attempts_{$purpose}_{$email}";
        $attempts = (int) Cache::get($attemptsKey, 0);

        if ($attempts >= self::MAX_ATTEMPTS) {
            DB::table('otp_codes')
                ->where('email', $email)
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->delete();

            throw ValidationException::withMessages([
                'otp' => ['Too many failed OTP attempts. Please request a new OTP.'],
            ]);
        }

        $record = DB::table('otp_codes')
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->where('expires_at', '>=', now())
            ->latest('id')
            ->first();

        if (! $record || ! password_verify($otp, $record->code_hash)) {
            Cache::put($attemptsKey, $attempts + 1, now()->addMinutes(10));
            throw ValidationException::withMessages(['otp' => ['Invalid or expired OTP.']]);
        }

        Cache::forget($attemptsKey);

        if ($consume) {
            DB::table('otp_codes')->where('id', $record->id)->update(['used_at' => now()]);
        }

        $user = User::query()->where('email', $email)->firstOrFail();
        $user->forceFill(['is_active' => true, 'email_verified_at' => $user->email_verified_at ?: now()])->save();

        return $user->refresh()->load('role');
    }

    private function store(string $email, string $purpose, ?string $ip, ?int $userId = null): string
    {
        $normalizedEmail = strtolower(trim($email));
        $code = (string) random_int(100000, 999999);

        Cache::forget("otp_attempts_{$purpose}_{$normalizedEmail}");

        DB::table('otp_codes')->insert([
            'user_id' => $userId,
            'email' => $normalizedEmail,
            'purpose' => $purpose,
            'code_hash' => password_hash($code, PASSWORD_DEFAULT),
            'ip_address' => $ip,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (app()->environment(['local', 'development', 'testing'])) {
            logger()->info('Fitnez OTP generated', ['email' => $normalizedEmail, 'purpose' => $purpose, 'otp' => $code]);
        } else {
            logger()->info('Fitnez OTP generated', ['email' => $normalizedEmail, 'purpose' => $purpose]);
        }

        return $code;
    }
}
