<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailOtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class EmailOtpController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        $challenge = DB::table('email_otp_challenges')
            ->where('id', (int) $request->session()->get('pending_login_challenge_id', 0))
            ->first();

        if ($challenge === null || $challenge->consumed_at !== null) {
            $request->session()->forget('pending_login_challenge_id');

            return redirect()->route('login')
                ->withErrors(['email' => 'Sign in again to request a new one-time code.']);
        }

        $email = User::query()->whereKey($challenge->user_id)->value('email');

        if ($email === null) {
            $request->session()->forget('pending_login_challenge_id');

            return redirect()->route('login');
        }

        return view('auth.verify-otp', ['email' => $email]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $challengeId = (int) $request->session()->get('pending_login_challenge_id', 0);
        $maxAttempts = (int) config('auth.email_otp.max_attempts', 5);

        $result = DB::transaction(function () use ($challengeId, $validated, $maxAttempts, $request): string {
            $challenge = DB::table('email_otp_challenges')
                ->where('id', $challengeId)
                ->lockForUpdate()
                ->first();

            if ($challenge === null || $challenge->consumed_at !== null) {
                return 'invalid';
            }

            if (Carbon::parse($challenge->expires_at)->lessThanOrEqualTo(now())) {
                return 'expired';
            }

            if ((int) $challenge->attempts >= $maxAttempts) {
                return 'locked';
            }

            if (! Hash::check($validated['code'], $challenge->code_hash)) {
                DB::table('email_otp_challenges')
                    ->where('id', $challengeId)
                    ->increment('attempts', 1, ['updated_at' => now()]);

                return 'incorrect';
            }

            $user = User::query()->find($challenge->user_id);

            if ($user === null) {
                return 'invalid';
            }

            DB::table('email_otp_challenges')
                ->where('id', $challengeId)
                ->update(['consumed_at' => now(), 'updated_at' => now()]);

            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            Auth::login($user);
            $request->session()->regenerate();
            $request->session()->forget('pending_login_challenge_id');

            return 'verified';
        });

        if ($result === 'verified') {
            return redirect()->route('dashboard');
        }

        if ($result === 'invalid') {
            $request->session()->forget('pending_login_challenge_id');

            return redirect()->route('login')
                ->withErrors(['email' => 'Sign in again to request a new one-time code.']);
        }

        $message = match ($result) {
            'expired' => 'This code has expired. Request a new one.',
            'locked' => 'Too many incorrect codes. Request a new one.',
            default => 'That code is not correct.',
        };

        return back()->withErrors(['code' => $message]);
    }

    public function resend(Request $request, EmailOtpService $emailOtpService): RedirectResponse
    {
        $challenge = DB::table('email_otp_challenges')
            ->where('id', (int) $request->session()->get('pending_login_challenge_id', 0))
            ->first();

        if ($challenge === null || $challenge->consumed_at !== null) {
            $request->session()->forget('pending_login_challenge_id');

            return redirect()->route('login')
                ->withErrors(['email' => 'Sign in again to request a new one-time code.']);
        }

        $user = User::query()->find($challenge->user_id);

        if ($user === null) {
            $request->session()->forget('pending_login_challenge_id');

            return redirect()->route('login');
        }

        try {
            $newChallengeId = $emailOtpService->issue($user);
        } catch (\App\Exceptions\EmailDeliveryException $e) {
            $request->session()->forget('pending_login_challenge_id');

            return redirect()->route('login')->withErrors(['email' => $e->getMessage()]);
        }

        $request->session()->put('pending_login_challenge_id', $newChallengeId);

        return redirect()->route('otp.show')->with('status', 'A new one-time sign-in code has been sent.');
    }
}
