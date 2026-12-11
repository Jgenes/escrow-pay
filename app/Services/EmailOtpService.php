<?php

namespace App\Services;

use App\Exceptions\EmailDeliveryException;
use App\Mail\LoginOtpMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailOtpService
{
    /**
     * Issue a fresh one-time sign-in code and email it to the user.
     *
     * @throws \App\Exceptions\EmailDeliveryException when the mail transport rejects the message
     */
    public function issue(User $user): int
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresInMinutes = (int) config('auth.email_otp.expires_minutes', 10);

        $challengeId = DB::transaction(function () use ($user, $code, $expiresInMinutes): int {
            DB::table('email_otp_challenges')
                ->where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now(), 'updated_at' => now()]);

            return DB::table('email_otp_challenges')->insertGetId([
                'user_id' => $user->id,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes($expiresInMinutes),
                'attempts' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            Mail::to($user->email)->send(new LoginOtpMail($code, $expiresInMinutes));
        } catch (TransportExceptionInterface $e) {
            // The code was never delivered: retire the challenge so it cannot
            // be used, record the transport error for operators, and surface a
            // friendly, retryable message instead of a server error.
            DB::table('email_otp_challenges')
                ->where('id', $challengeId)
                ->update(['consumed_at' => now(), 'updated_at' => now()]);

            Log::error('Login OTP email delivery failed.', [
                'user_id' => $user->id,
                'mailer' => (string) config('mail.default'),
                'error' => $e->getMessage(),
            ]);

            throw new EmailDeliveryException(
                'We could not send a sign-in code to your email right now. Please try again in a few minutes.',
                previous: $e,
            );
        }

        return $challengeId;
    }
}
