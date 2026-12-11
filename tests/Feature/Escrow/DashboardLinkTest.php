<?php

declare(strict_types=1);

use App\Enums\PlatformRole;
use App\Services\Escrow\RefundService;
use Database\Seeders\DatabaseSeeder;

it('shows real escrow activity on the dashboard once funds are held', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();

    $transaction = $this->makeTransaction(['buyer' => $buyer]);
    $this->fundTransaction($transaction, null, $buyer);

    $response = $this->actingAs($buyer)->get(route('dashboard'));

    $response->assertOk()
        ->assertSee('Escrow activity')
        ->assertSee('1 active')
        ->assertSee('TZS 100,000')
        ->assertSee('held')
        ->assertSee(route('escrow.index'), false)
        ->assertDontSee('Coming soon')
        ->assertDontSee('No active agreements');
});

it('keeps dashboard escrow holdings separated by currency', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();

    $tzs = $this->makeTransaction(['buyer' => $buyer, 'currency' => 'TZS', 'amount' => '100000.00']);
    $this->fundTransaction($tzs, null, $buyer);

    $usd = $this->makeTransaction(['buyer' => $buyer, 'currency' => 'USD', 'amount' => '500.00']);
    $this->fundTransaction($usd, null, $buyer);

    $response = $this->actingAs($buyer)->get(route('dashboard'));

    $response->assertOk()
        ->assertSee('2 active')
        ->assertSee('TZS 100,000')
        ->assertSee('USD 500');
});

it('links the dashboard escrow entry points to working pages', function () {
    $this->seedEscrow();
    $user = $this->makeEscrowParty();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('escrow.index'), false)
        ->assertSee(route('escrow.create'), false)
        ->assertSee(route('api-tokens.index'), false);

    $this->actingAs($user)->get(route('escrow.index'))->assertOk();
    $this->actingAs($user)->get(route('escrow.create'))->assertOk();
    $this->actingAs($user)->get(route('api-tokens.index'))->assertOk();
});

it('shows seeded industries in escrow pickers after default database seeding', function () {
    $this->seed(DatabaseSeeder::class);
    $user = $this->makeEscrowParty();
    $industries = [
        'Agriculture',
        'Automotive',
        'Construction',
        'Education',
        'Ecommerce',
        'Events',
        'Freelancing',
        'General',
        'Tourism',
        'Transport',
    ];

    $createResponse = $this->actingAs($user)->get(route('escrow.create'));
    $createResponse->assertOk();

    $indexResponse = $this->get(route('escrow.index'));
    $indexResponse->assertOk();

    foreach ($industries as $industry) {
        $createResponse->assertSee($industry);
        $indexResponse->assertSee($industry);
    }
});

it('filters customer and admin transaction registers by amount and creation date', function () {
    $this->seedEscrow();
    $buyer = $this->makeEscrowParty();
    $earlier = $this->makeTransaction([
        'buyer' => $buyer,
        'title' => 'Earlier low value agreement',
        'amount' => '400.00',
    ]);
    $this->makeTransaction([
        'buyer' => $buyer,
        'title' => 'Recent high value agreement',
        'amount' => '900.00',
    ]);
    $earlier->forceFill([
        'created_at' => now()->subDays(10),
        'updated_at' => now()->subDays(10),
    ])->save();

    $filters = [
        'created_from' => now()->subDays(2)->toDateString(),
        'created_to' => today()->toDateString(),
        'amount_min' => '500',
        'amount_max' => '1000',
    ];

    $customerResponse = $this->actingAs($buyer)->get(route('escrow.index', $filters));
    $customerResponse->assertOk()
        ->assertSee('Recent high value agreement')
        ->assertDontSee('Earlier low value agreement');

    $admin = $this->makeEscrowParty(['role' => PlatformRole::FINANCE_ADMIN]);
    $adminResponse = $this->actingAs($admin)->get(route('admin.escrow.transactions', $filters));
    $adminResponse->assertOk()
        ->assertSee('Recent high value agreement')
        ->assertDontSee('Earlier low value agreement');

    $customerZeroAmountResponse = $this->actingAs($buyer)->get(route('escrow.index', ['amount_max' => '0']));
    $customerZeroAmountResponse->assertOk()
        ->assertSee('No transactions match these filters.')
        ->assertDontSee('Recent high value agreement');

    $adminZeroAmountResponse = $this->actingAs($admin)->get(route('admin.escrow.transactions', ['amount_max' => '0']));
    $adminZeroAmountResponse->assertOk()
        ->assertSee('No transactions match this search.')
        ->assertDontSee('Recent high value agreement');
});

it('shows admin performance metrics without combining transaction currencies', function () {
    $this->seedEscrow();
    $this->makeTransaction(['currency' => 'TZS', 'amount' => '1000.00']);
    $this->makeTransaction(['currency' => 'USD', 'amount' => '200.00']);
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);

    $response = $this->actingAs($admin)->get(route('admin.escrow.index'));

    $response->assertOk()
        ->assertSee('TZS volume')
        ->assertSee('USD volume')
        ->assertSee('Volume TZS 1,000.00')
        ->assertSee('Volume USD 200.00')
        ->assertSee('Lifecycle distribution');
});

it('renders every escrow administration page with shared navigation', function () {
    $this->seedEscrow();
    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    $pages = [
        'admin.escrow.index',
        'admin.escrow.transactions',
        'admin.escrow.disputes',
        'admin.escrow.ledger',
        'admin.escrow.risk',
        'admin.escrow.providers',
        'admin.escrow.workflows',
        'admin.escrow.settlements',
        'admin.escrow.templates',
        'admin.escrow.users',
        'admin.escrow.audit',
    ];

    foreach ($pages as $page) {
        $this->actingAs($admin)->get(route($page))
            ->assertOk()
            ->assertSee('aria-label="Escrow administration"', false);
    }
});

it('shows the escrow admin entry only to authorized staff', function () {
    $this->seedEscrow();

    $businessUser = $this->makeEscrowParty();
    $this->actingAs($businessUser)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee(route('admin.escrow.index'), false);

    $admin = $this->makeEscrowParty(['role' => PlatformRole::SUPER_ADMIN]);
    $this->actingAs($admin)->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('admin.escrow.index'), false);

    $this->actingAs($admin)->get(route('admin.escrow.index'))->assertOk();
});

it('counts only the user own agreements and skips closed ones', function () {
    $this->seedEscrow();
    $my = $this->makeEscrowParty();
    $stranger = $this->makeEscrowParty();

    $mine = $this->makeTransaction(['buyer' => $my]);
    $this->fundTransaction($mine, null, $my);

    $notMine = $this->makeTransaction(['buyer' => $stranger]);
    $this->fundTransaction($notMine, null, $stranger);

    $response = $this->actingAs($my)->get(route('dashboard'));

    $response->assertOk()->assertSee('1 active')->assertSee('TZS 100,000');

    // Close the agreement: it leaves the dashboard summary entirely.
    app(RefundService::class)->refund($mine->fresh(), '100000.00', $my, 'walked away');
    $this->actingAs($my)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('No active agreements');
});
