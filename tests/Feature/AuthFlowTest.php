<?php

use App\Mail\LoginOtpMail;
use App\Models\DepositRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('registration and login screens render while the dashboard stays protected', function () {
    $this->get(route('register'))->assertOk()->assertSee('Create your account');
    $this->get(route('login'))->assertOk()->assertSee('Log in to Airlipa');
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('dashboard shows an empty transaction chart instead of the dial promotion', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Money flow')
        ->assertSee('No transactions yet')
        ->assertSee('Escrow')
        ->assertSee('Escrow activity')
        ->assertSee('No active agreements')
        ->assertSee('Shop services')
        ->assertSee(route('send.create'), false)
        ->assertSee(route('escrow.index'), false)
        ->assertSee(route('escrow.create'), false)
        ->assertSee(route('api-tokens.index'), false)
        ->assertSee('API keys')
        ->assertSee('Business KYC')
        ->assertSee('Support')
        ->assertSee('About us')
        ->assertDontSee('*149*46*20#');
});

test('deposit page displays mobile money fields for an authenticated user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('deposit.create'))
        ->assertOk()
        ->assertSee('Add money to Airlipa')
        ->assertSee('Mobile money')
        ->assertSee('Bank deposit')
        ->assertSee('Bank transfer details')
        ->assertSee('name="bank_name"', false)
        ->assertSee('name="account_holder_name"', false)
        ->assertSee('name="transaction_reference"', false)
        ->assertSee('Submit for verification')
        ->assertSee('Never enter your bank password, PIN, or one-time code here.')
        ->assertSee('Tanzania')
        ->assertSee('name="amount"', false)
        ->assertSee('name="phone_number"', false)
        ->assertSee('M-Pesa')
        ->assertSee('Airtel Money')
        ->assertSee('alt="Tigo Pesa, now Mixx by Yas"', false)
        ->assertSee('alt="Selcom"', false)
        ->assertSee('alt="CRDB Bank"', false)
        ->assertSee('alt="NMB Bank"', false)
        ->assertSee('alt="NBC Bank"', false);
});

test('deposit form validates inputs and does not claim to charge when no provider is configured', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('deposit.create'))
        ->post(route('deposit.store'), [
            'country' => 'TZ',
            'amount' => '10000',
            'phone_number' => '71234',
        ])
        ->assertRedirect(route('deposit.create'))
        ->assertSessionHasErrors('phone_number');

    $this->post(route('deposit.store'), [
        'country' => 'TZ',
        'amount' => '10000',
        'phone_number' => '712345678',
    ])
        ->assertRedirect(route('deposit.create'))
        ->assertSessionHas('deposit_notice', 'Mobile money deposits are not available yet. No funds were charged.');
});

test('bank deposit details create a pending verification request without crediting a wallet', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('deposit.bank.store'), [
            'bank_name' => 'Sample Bank',
            'account_holder_name' => 'Asha Sample',
            'amount' => '25000',
            'transaction_reference' => '  SAMPLE-TRANSFER-001  ',
            'transfer_date' => today()->toDateString(),
            'transfer_completed' => '1',
            'deposit_method' => 'bank',
        ])
        ->assertRedirect(route('deposit.create'))
        ->assertSessionHas('active_deposit_tab', 'bank')
        ->assertSessionHas('deposit_notice');

    $this->assertDatabaseHas('deposit_requests', [
        'user_id' => $user->id,
        'bank_name' => 'Sample Bank',
        'account_holder_name' => 'Asha Sample',
        'amount' => '25000.00',
        'transaction_reference' => 'SAMPLE-TRANSFER-001',
        'status' => 'pending',
    ]);

    expect(DB::table('deposit_requests')->count())->toBe(1);
});

test('bank deposit rejects missing confirmation, future dates, and duplicate references', function () {
    $user = User::factory()->create();
    $existingRequest = DepositRequest::factory()->create([
        'transaction_reference' => 'EXISTING-TRANSFER-001',
    ]);

    $this->actingAs($user)
        ->from(route('deposit.create'))
        ->post(route('deposit.bank.store'), [
            'bank_name' => 'Sample Bank',
            'account_holder_name' => 'Asha Sample',
            'amount' => '25000',
            'transaction_reference' => $existingRequest->transaction_reference,
            'transfer_date' => today()->addDay()->toDateString(),
            'deposit_method' => 'bank',
        ])
        ->assertRedirect(route('deposit.create'))
        ->assertSessionHasErrors(['transfer_completed', 'transfer_date', 'transaction_reference']);

    expect(DB::table('deposit_requests')->count())->toBe(1);
});

test('registration creates a normalized account and directs the user to login', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Asha Sample',
        'email' => 'ASHA@EXAMPLE.COM',
        'phone_number' => '712345678',
        'password' => 'valid-password-123',
        'password_confirmation' => 'valid-password-123',
    ]);

    $response->assertRedirect(route('login'));
    $this->assertDatabaseHas('users', [
        'name' => 'Asha Sample',
        'email' => 'asha@example.com',
        'phone_number' => '712345678',
        'nida_verified_at' => null,
    ]);
    expect(session('pending_nida_user_id'))->toBeNull();
});

test('registration rejects an email that already exists with different casing', function () {
    User::factory()->create(['email' => 'asha@example.com']);

    $this->post(route('register.store'), [
        'name' => 'Asha Sample',
        'email' => 'ASHA@EXAMPLE.COM',
        'phone_number' => '712345678',
        'password' => 'valid-password-123',
        'password_confirmation' => 'valid-password-123',
    ])->assertSessionHasErrors('email');

    expect(User::query()->count())->toBe(1);
});

test('registration rejects a phone number already linked to another account', function () {
    User::factory()->create(['phone_number' => '712345678']);

    $this->post(route('register.store'), [
        'name' => 'Asha Sample',
        'email' => 'asha@example.com',
        'phone_number' => '712345678',
        'password' => 'valid-password-123',
        'password_confirmation' => 'valid-password-123',
    ])->assertSessionHasErrors('phone_number');

    expect(User::query()->count())->toBe(1);
});

test('a matching mock NIDA record verifies the account without storing its identifier', function () {
    $user = User::factory()->create([
        'name' => 'Asha Sample',
        'nida_verified_at' => null,
    ]);

    $this->withSession(['pending_nida_user_id' => $user->id])
        ->get(route('nida.show'))
        ->assertOk();

    $response = $this->post(route('nida.store'), ['nida_number' => 'demo-nida-001']);

    $response->assertRedirect(route('login'));
    expect($user->fresh()->nida_verified_at)->not->toBeNull();
    expect(Schema::hasColumn('users', 'nida_number'))->toBeFalse();
});

test('NIDA verification rejects unknown, mismatched, and disabled mock records', function () {
    $user = User::factory()->create([
        'name' => 'Different Person',
        'nida_verified_at' => null,
    ]);

    $this->withSession(['pending_nida_user_id' => $user->id])
        ->post(route('nida.store'), ['nida_number' => 'UNKNOWN-RECORD'])
        ->assertSessionHasErrors('nida_number');

    $this->post(route('nida.store'), ['nida_number' => 'DEMO-NIDA-001'])
        ->assertSessionHasErrors('nida_number');

    config(['services.nida.driver' => 'external']);

    $this->get(route('nida.show'))
        ->assertOk()
        ->assertDontSee('DEMO-NIDA-001');

    $this->post(route('nida.store'), ['nida_number' => 'DEMO-NIDA-001'])
        ->assertSessionHasErrors('nida_number');

    expect($user->fresh()->nida_verified_at)->toBeNull();
});

test('password login sends an OTP without requiring NIDA verification', function () {
    Mail::fake();

    $user = User::factory()->create([
        'nida_verified_at' => null,
        'password' => Hash::make('valid-password-123'),
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'valid-password-123',
    ])->assertRedirect(route('otp.show'));

    Mail::assertSent(LoginOtpMail::class, fn (LoginOtpMail $mail): bool => $mail->hasTo($user->email));
    expect(session('pending_nida_user_id'))->toBeNull();
});

test('password login sends a hashed one-time code and verifies email on successful login', function () {
    Mail::fake();

    $user = User::factory()->unverified()->create([
        'nida_verified_at' => now(),
        'password' => Hash::make('valid-password-123'),
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'valid-password-123',
    ])->assertRedirect(route('otp.show'));

    $this->get(route('otp.show'))->assertOk()->assertSee($user->email);

    $code = null;
    Mail::assertSent(LoginOtpMail::class, function (LoginOtpMail $mail) use (&$code, $user): bool {
        $code = $mail->code;

        return $mail->hasTo($user->email);
    });

    $challenge = DB::table('email_otp_challenges')->where('user_id', $user->id)->first();
    expect($challenge)->not->toBeNull()
        ->and(Hash::check($code, $challenge->code_hash))->toBeTrue();

    $this->post(route('otp.store'), ['code' => $code])->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertOk()->assertSee($user->name);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->email_verified_at)->not->toBeNull();
    expect(DB::table('email_otp_challenges')->find($challenge->id)->consumed_at)->not->toBeNull();
});

test('incorrect and expired OTPs do not authenticate the user', function () {
    Mail::fake();

    $user = User::factory()->unverified()->create([
        'nida_verified_at' => now(),
        'password' => Hash::make('valid-password-123'),
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'valid-password-123',
    ]);

    $code = null;
    Mail::assertSent(LoginOtpMail::class, function (LoginOtpMail $mail) use (&$code): bool {
        $code = $mail->code;

        return true;
    });

    $wrongCode = $code === '000000' ? '000001' : '000000';
    $this->post(route('otp.store'), ['code' => $wrongCode])
        ->assertSessionHasErrors('code');

    $challenge = DB::table('email_otp_challenges')->where('user_id', $user->id)->first();
    DB::table('email_otp_challenges')
        ->where('id', $challenge->id)
        ->update(['expires_at' => now()->subMinute()]);

    $this->post(route('otp.store'), ['code' => $code])
        ->assertSessionHasErrors('code');

    $this->assertGuest();
    expect(DB::table('email_otp_challenges')->find($challenge->id)->attempts)->toBe(1);
});

test('resending an OTP retires the previous challenge and allows the new code', function () {
    Mail::fake();

    $user = User::factory()->unverified()->create([
        'nida_verified_at' => now(),
        'password' => Hash::make('valid-password-123'),
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'valid-password-123',
    ]);

    $oldChallengeId = session('pending_login_challenge_id');
    $this->post(route('otp.resend'))->assertRedirect(route('otp.show'));
    $newChallengeId = session('pending_login_challenge_id');

    expect($newChallengeId)->not->toBe($oldChallengeId);
    expect(DB::table('email_otp_challenges')->find($oldChallengeId)->consumed_at)->not->toBeNull();

    $codes = [];
    Mail::assertSentTimes(LoginOtpMail::class, 2);
    Mail::assertSent(LoginOtpMail::class, function (LoginOtpMail $mail) use (&$codes, $user): bool {
        $codes[] = $mail->code;

        return $mail->hasTo($user->email);
    });

    $newChallenge = DB::table('email_otp_challenges')->find($newChallengeId);
    expect($codes)->toHaveCount(2)
        ->and(Hash::check($codes[1], $newChallenge->code_hash))->toBeTrue();

    $this->post(route('otp.store'), ['code' => $codes[1]])
        ->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});
