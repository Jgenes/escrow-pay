<?php

use App\Models\DemoTransfer;
use App\Models\DemoWallet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('send money page shows all three methods and identifies the demo balance', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('send.create'))
        ->assertOk()
        ->assertSee('Send money')
        ->assertSee('Mobile money')
        ->assertSee('Bank')
        ->assertSee('Airlipa')
        ->assertSee('Demo only — no real money moves.')
        ->assertSee('TZS 1,000,000')
        ->assertSee('name="send_method"', false);

    $this->assertDatabaseHas('demo_wallets', [
        'user_id' => $user->id,
        'balance' => 1000000,
    ]);
});

test('mobile money sends debit the demo wallet and do not call a provider', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('send.store'), [
            'send_method' => 'mobile_money',
            'mobile_provider' => 'mpesa',
            'recipient_phone' => '712345678',
            'amount' => 25000,
        ])
        ->assertRedirect(route('send.create'))
        ->assertSessionHas('active_send_tab', 'mobile_money')
        ->assertSessionHas('send_notice');

    $this->assertDatabaseHas('demo_transfers', [
        'sender_user_id' => $user->id,
        'method' => 'mobile_money',
        'provider' => 'mpesa',
        'recipient_phone' => '712345678',
        'amount' => 25000,
        'fee' => 500,
        'status' => 'simulated',
    ]);

    $this->assertDatabaseHas('demo_wallets', [
        'user_id' => $user->id,
        'balance' => 974500,
    ]);
    expect(DemoWallet::query()->count())->toBe(1);
});

test('bank sends keep only the account number last four digits', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('send.store'), [
            'send_method' => 'bank',
            'bank_provider' => 'nmb',
            'recipient_name' => 'Sample Recipient',
            'account_number' => '123456789012',
            'amount' => 100000,
        ])
        ->assertRedirect(route('send.create'));

    $this->assertDatabaseHas('demo_transfers', [
        'sender_user_id' => $user->id,
        'method' => 'bank',
        'provider' => 'nmb',
        'recipient_account_last_four' => '9012',
        'amount' => 100000,
        'fee' => 1000,
        'status' => 'simulated',
    ]);

    $storedTransfer = DB::table('demo_transfers')->first();
    expect((array) $storedTransfer)->not->toHaveKey('account_number')
        ->and(json_encode($storedTransfer))->not->toContain('123456789012');
});

test('bank account numbers are not flashed back after validation fails', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('send.create'))
        ->post(route('send.store'), [
            'send_method' => 'bank',
            'bank_provider' => 'nmb',
            'recipient_name' => 'Sample Recipient',
            'account_number' => '123456789012',
            'amount' => 'invalid',
        ])
        ->assertRedirect(route('send.create'))
        ->assertSessionHasErrors('amount');

    expect(session('_old_input'))->not->toHaveKey('account_number');
    expect(DemoTransfer::query()->count())->toBe(0);
});

test('Airlipa sends credit another registered user demo wallet without a fee', function () {
    $sender = User::factory()->create();
    $recipient = User::factory()->create(['phone_number' => '712345678']);

    $this->actingAs($sender)
        ->post(route('send.store'), [
            'send_method' => 'airlipa',
            'recipient_identifier' => '712345678',
            'amount' => 20000,
        ])
        ->assertRedirect(route('send.create'))
        ->assertSessionHas('active_send_tab', 'airlipa');

    $this->assertDatabaseHas('demo_transfers', [
        'sender_user_id' => $sender->id,
        'recipient_user_id' => $recipient->id,
        'method' => 'airlipa',
        'recipient_phone' => '712345678',
        'amount' => 20000,
        'fee' => 0,
        'status' => 'simulated',
    ]);
    $this->assertDatabaseHas('demo_wallets', [
        'user_id' => $sender->id,
        'balance' => 980000,
    ]);
    $this->assertDatabaseHas('demo_wallets', [
        'user_id' => $recipient->id,
        'balance' => 1020000,
    ]);
});

test('Airlipa sends reject unknown recipients without creating ledger entries', function () {
    $sender = User::factory()->create();

    $this->actingAs($sender)
        ->from(route('send.create'))
        ->post(route('send.store'), [
            'send_method' => 'airlipa',
            'recipient_identifier' => '799999999',
            'amount' => 20000,
        ])
        ->assertRedirect(route('send.create'))
        ->assertSessionHasErrors('recipient_identifier');

    expect(DemoTransfer::query()->count())->toBe(0)
        ->and(DemoWallet::query()->count())->toBe(0);
});

test('Airlipa control numbers can receive demo payments', function () {
    $sender = User::factory()->create();
    $recipient = User::factory()->create();

    $this->actingAs($recipient)
        ->post(route('control-numbers.store'))
        ->assertRedirect(route('control-numbers.show'));

    $controlNumber = $recipient->fresh()->control_number;

    $this->actingAs($sender)
        ->post(route('send.store'), [
            'send_method' => 'airlipa',
            'recipient_identifier' => $controlNumber,
            'amount' => 20000,
        ])
        ->assertRedirect(route('send.create'));

    $this->assertDatabaseHas('demo_transfers', [
        'sender_user_id' => $sender->id,
        'recipient_user_id' => $recipient->id,
        'method' => 'airlipa',
        'recipient_phone' => null,
        'amount' => 20000,
        'fee' => 0,
        'status' => 'simulated',
    ]);
    $this->assertDatabaseHas('demo_wallets', [
        'user_id' => $recipient->id,
        'balance' => 1020000,
    ]);
});

test('sends fail without changing the balance when the amount and fee exceed available demo funds', function () {
    $user = User::factory()->create();
    DemoWallet::factory()->for($user)->create(['balance' => 1000]);

    $this->actingAs($user)
        ->from(route('send.create'))
        ->post(route('send.store'), [
            'send_method' => 'mobile_money',
            'mobile_provider' => 'mpesa',
            'recipient_phone' => '712345678',
            'amount' => 1000,
        ])
        ->assertRedirect(route('send.create'))
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseHas('demo_wallets', [
        'user_id' => $user->id,
        'balance' => 1000,
    ]);
    expect(DemoTransfer::query()->count())->toBe(0);
});

test('sends fail when the demo daily limit has already been reached', function () {
    $user = User::factory()->create();
    DemoWallet::factory()->for($user)->create(['balance' => 2000000]);
    DemoTransfer::factory()->for($user, 'sender')->count(2)->create([
        'amount' => 500000,
        'fee' => 5000,
    ]);

    $this->actingAs($user)
        ->from(route('send.create'))
        ->post(route('send.store'), [
            'send_method' => 'mobile_money',
            'mobile_provider' => 'mpesa',
            'recipient_phone' => '712345678',
            'amount' => 1,
        ])
        ->assertRedirect(route('send.create'))
        ->assertSessionHasErrors('amount');

    $this->assertDatabaseHas('demo_wallets', [
        'user_id' => $user->id,
        'balance' => 2000000,
    ]);
    expect(DemoTransfer::query()->count())->toBe(2);
});

test('legacy users can add a unique Airlipa phone number from the send page', function () {
    $user = User::factory()->create(['phone_number' => null]);

    $this->actingAs($user)
        ->post(route('send.phone-number.store'), ['phone_number' => '712345678'])
        ->assertRedirect(route('send.create'))
        ->assertSessionHas('send_notice');

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'phone_number' => '712345678',
    ]);
});

test('send money routes require authentication', function () {
    $this->get(route('send.create'))->assertRedirect(route('login'));
    $this->post(route('send.store'), [])->assertRedirect(route('login'));
});
