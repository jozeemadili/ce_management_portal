<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * "Forgot password" for the portal and the app: the person gives their
 * phone number (main or extra) or email, a 6-digit code is sent by SMS to
 * the account's phone, and only with that code can a new password be set.
 * Codes last 10 minutes, allow 5 wrong tries, and can be re-sent after 60s.
 */
class PasswordResetCodes
{
    public const MINUTES = 10;
    private const MAX_TRIES = 5;
    private const RESEND_SECONDS = 60;

    public function __construct(private SmsService $sms)
    {
    }

    /**
     * Finds the account and texts it a code.
     *
     * @return array{ok: bool, message: string, user?: User, masked_phone?: string}
     */
    public function start(?string $login): array
    {
        $user = AccountLogin::findUser((string) $login);

        if (!$user) {
            return ['ok' => false, 'message' => 'No account was found with that phone number or email.'];
        }
        if ($user->status !== 'Active') {
            return ['ok' => false, 'message' => 'This account has been deactivated. Please contact the church office.'];
        }
        if (!$user->mobile) {
            return ['ok' => false, 'message' => 'This account has no phone number to send a code to. Please ask the church office to reset your password.'];
        }

        $state = Cache::get($this->key($user));
        if ($state && now()->timestamp - ($state['sent_at'] ?? 0) < self::RESEND_SECONDS) {
            return ['ok' => true, 'user' => $user, 'masked_phone' => $this->mask($user),
                'message' => 'A code was just sent to ' . $this->mask($user) . '. Please wait a minute before asking for another.'];
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($this->key($user), ['hash' => Hash::make($code), 'tries' => 0, 'sent_at' => now()->timestamp], now()->addMinutes(self::MINUTES));

        $result = $this->sms->send('0' . $user->mobile, "Your My Church password reset code is {$code}. It expires in " . self::MINUTES . " minutes. Do not share it with anyone.");
        if (!($result['success'] ?? false)) {
            Cache::forget($this->key($user));

            return ['ok' => false, 'message' => 'We could not send the SMS right now. Please try again in a moment.'];
        }

        return ['ok' => true, 'user' => $user, 'masked_phone' => $this->mask($user),
            'message' => 'We sent a 6-digit code by SMS to ' . $this->mask($user) . '.'];
    }

    /**
     * Checks the code and sets the new password. Signs the person out of the app.
     *
     * @return array{ok: bool, message: string}
     */
    public function complete(User $user, ?string $code, string $password): array
    {
        $state = Cache::get($this->key($user));
        if (!$state) {
            return ['ok' => false, 'message' => 'The code has expired. Please ask for a new one.'];
        }

        if (!Hash::check(preg_replace('/\D/', '', (string) $code), $state['hash'])) {
            $state['tries'] = ($state['tries'] ?? 0) + 1;
            if ($state['tries'] >= self::MAX_TRIES) {
                Cache::forget($this->key($user));

                return ['ok' => false, 'message' => 'Too many wrong codes. Please ask for a new one.'];
            }
            Cache::put($this->key($user), $state, now()->addMinutes(self::MINUTES));

            return ['ok' => false, 'message' => 'That code is not correct. ' . (self::MAX_TRIES - $state['tries']) . ' tries left.'];
        }

        Cache::forget($this->key($user));
        $user->forceFill([
            'password' => Hash::make($password),
            'must_change_password' => false,
            'is_first_time_pin' => false,
        ])->save();
        DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $user->id)->delete();

        return ['ok' => true, 'message' => 'Password updated. You can now log in with your new password.'];
    }

    public function mask(User $user): string
    {
        $phone = '0' . $user->mobile;

        return substr($phone, 0, 3) . '••••' . substr($phone, -3);
    }

    private function key(User $user): string
    {
        return 'password-reset-code:' . $user->id;
    }
}
