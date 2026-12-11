<?php

namespace App\Services;

use App\Mail\LoginOtpMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class EmailOtpService
{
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

        Mail::to($user->email)->send(new LoginOtpMail($code, $expiresInMinutes));

        return $challengeId;
    }
}
