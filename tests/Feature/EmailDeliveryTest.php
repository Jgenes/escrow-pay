<?php

declare(strict_types=1);

use App\Mail\LoginOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

uses(RefreshDatabase::class);

test('login shows a friendly error instead of a 500 when email delivery fails', function () {
    $user = User::factory()->create();

    Mail::shouldReceive('to')->once()->andThrow(new TransportException('SMTP down'));

    $response = $this->followingRedirects()
        ->from(route('login'))
        ->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

    $response->assertOk()
        ->assertSee('We could not send a sign-in code to your email right now. Please try again in a few minutes.');

    expect(substr_count($response->getContent(), 'We could not send a sign-in code to your email right now. Please try again in a few minutes.'))
        ->toBe(1);

    expect(session('pending_login_challenge_id'))->toBeNull();

    // The undelivered code is retired and can never be redeemed.
    expect(DB::table('email_otp_challenges')->where('user_id', $user->id)->whereNull('consumed_at')->count())->toBe(0)
        ->and(DB::table('email_otp_challenges')->where('user_id', $user->id)->count())->toBe(1);

    $this->assertGuest();
});

test('login emails the sign-in code and keeps the challenge when delivery works', function () {
    Mail::fake();
    $user = User::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertRedirect(route('otp.show'));

    Mail::assertSent(LoginOtpMail::class, fn (LoginOtpMail $mail) => $mail->hasTo($user->email));

    $challengeId = session('pending_login_challenge_id');
    expect($challengeId)->not->toBeNull()
        ->and(DB::table('email_otp_challenges')->where('id', $challengeId)->whereNull('consumed_at')->exists())->toBeTrue();
});

test('wrong credentials never trigger an email or a challenge', function () {
    Mail::fake();
    $user = User::factory()->create();

    $this->from(route('login'))->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'not-the-password',
    ])->assertRedirect(route('login'))->assertSessionHasErrors('email');

    Mail::assertNothingSent();
    expect(DB::table('email_otp_challenges')->count())->toBe(0);
});

test('resending a code fails gracefully when email delivery is down', function () {
    $user = User::factory()->create();

    $challengeId = DB::table('email_otp_challenges')->insertGetId([
        'user_id' => $user->id,
        'code_hash' => 'undelivered-code-hash',
        'expires_at' => now()->addMinutes(10),
        'attempts' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Mail::shouldReceive('to')->once()->andThrow(new TransportException('SMTP down'));

    $response = $this->withSession(['pending_login_challenge_id' => $challengeId])
        ->post(route('otp.resend'));

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    expect(session('pending_login_challenge_id'))->toBeNull()
        ->and(DB::table('email_otp_challenges')->where('id', $challengeId)->value('consumed_at'))->not->toBeNull();
});

test('resending a code sends a fresh email when delivery works', function () {
    Mail::fake();
    $user = User::factory()->create();

    $challengeId = DB::table('email_otp_challenges')->insertGetId([
        'user_id' => $user->id,
        'code_hash' => 'old-code-hash',
        'expires_at' => now()->addMinutes(10),
        'attempts' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->withSession(['pending_login_challenge_id' => $challengeId])
        ->post(route('otp.resend'));

    $response->assertRedirect(route('otp.show'));
    Mail::assertSent(LoginOtpMail::class);

    $newChallengeId = session('pending_login_challenge_id');
    expect($newChallengeId)->not->toBeNull()
        ->and((int) $newChallengeId)->not->toBe((int) $challengeId)
        ->and(DB::table('email_otp_challenges')->where('id', $challengeId)->value('consumed_at'))->not->toBeNull();
});
