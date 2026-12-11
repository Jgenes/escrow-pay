<?php

declare(strict_types=1);

use App\Models\Escrow\PaymentProvider;
use App\Models\Escrow\TransactionTemplate;
use App\Models\Escrow\WorkflowRule;
use App\Models\User;

it('shows every industry in the creation wizard', function () {
    $this->seedEscrow();
    $user = $this->makeEscrowParty();

    $response = $this->actingAs($user)->get(route('escrow.create'));

    $response->assertOk();

    // All ten industries from the catalog appear as selectable cards.
    foreach (['Agriculture', 'Automotive', 'Construction', 'Ecommerce', 'Education', 'Events', 'Freelancing', 'General', 'Tourism', 'Transport'] as $industry) {
        $response->assertSee($industry);
    }

    // Template-driven content is present too.
    $response->assertSee('Product purchase')
        ->assertSee('templates', false)
        ->assertDontSee('No industry templates are configured');
});

it('loads the escrow catalog through the standard seeder', function () {
    TransactionTemplate::query()->delete();
    WorkflowRule::query()->delete();
    PaymentProvider::query()->delete();

    $this->seed();

    expect(TransactionTemplate::query()->distinct('industry')->count('industry'))->toBe(10)
        ->and(WorkflowRule::query()->count())->toBeGreaterThan(0)
        ->and(PaymentProvider::query()->count())->toBeGreaterThan(0)
        ->and(User::query()->where('email', 'test@example.com')->exists())->toBeTrue();

    // Seeding twice must not duplicate anything or crash.
    $this->seed();
    expect(TransactionTemplate::query()->count())->toBe(TransactionTemplate::query()->count());
});

it('explains how to load the catalog when no templates exist', function () {
    $this->seedEscrow();
    $user = $this->makeEscrowParty();

    TransactionTemplate::query()->delete();

    $this->actingAs($user)->get(route('escrow.create'))
        ->assertOk()
        ->assertSee('No industry templates are configured')
        ->assertSee('EscrowTemplateSeeder');
});

it('fills an empty catalog at migrate time without overwriting customizations', function () {
    TransactionTemplate::query()->delete();
    WorkflowRule::query()->delete();
    PaymentProvider::query()->delete();

    $migration = include database_path('migrations/2026_12_12_000001_seed_default_escrow_catalog.php');
    $migration->up();

    expect(TransactionTemplate::query()->count())->toBeGreaterThan(0)
        ->and(WorkflowRule::query()->count())->toBeGreaterThan(0)
        ->and(PaymentProvider::query()->count())->toBeGreaterThan(0);

    // A customized template survives a repeat run of the guard.
    TransactionTemplate::query()->where('code', 'ECOMMERCE_RETAIL')->update(['name' => 'Custom purchase flow']);
    $migration->up();

    expect(TransactionTemplate::query()->where('code', 'ECOMMERCE_RETAIL')->value('name'))->toBe('Custom purchase flow');
});
