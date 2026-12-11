<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PlatformRole;
use App\Models\Escrow\ExchangeRate;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo identities for local/test environments only. Credentials are
 * documented in docs/escrow-architecture.md and must never be reused in
 * production.
 */
class EscrowDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('EscrowDemoSeeder only runs in local/testing environments.');

            return;
        }

        $this->call([
            EscrowTemplateSeeder::class,
            PaymentProviderSeeder::class,
            EscrowWorkflowSeeder::class,
        ]);

        User::query()->updateOrCreate(
            ['email' => 'admin@airlipa.test'],
            ['name' => 'Airlipa Admin', 'password' => Hash::make('password'), 'role' => PlatformRole::SUPER_ADMIN, 'phone_number' => '711000001', 'nida_verified_at' => now()],
        );

        User::query()->updateOrCreate(
            ['email' => 'finance@airlipa.test'],
            ['name' => 'Finance Admin', 'password' => Hash::make('password'), 'role' => PlatformRole::FINANCE_ADMIN, 'phone_number' => '711000002', 'nida_verified_at' => now()],
        );

        User::query()->updateOrCreate(
            ['email' => 'disputes@airlipa.test'],
            ['name' => 'Dispute Officer', 'password' => Hash::make('password'), 'role' => PlatformRole::DISPUTE_OFFICER, 'phone_number' => '711000003', 'nida_verified_at' => now()],
        );

        User::query()->updateOrCreate(
            ['email' => 'compliance@airlipa.test'],
            ['name' => 'Compliance Officer', 'password' => Hash::make('password'), 'role' => PlatformRole::COMPLIANCE_OFFICER, 'phone_number' => '711000004', 'nida_verified_at' => now()],
        );

        User::query()->updateOrCreate(
            ['email' => 'buyer@airlipa.test'],
            ['name' => 'Demo Buyer', 'password' => Hash::make('password'), 'role' => PlatformRole::BUSINESS_USER, 'phone_number' => '711000005', 'nida_verified_at' => now()],
        );

        User::query()->updateOrCreate(
            ['email' => 'seller@airlipa.test'],
            ['name' => 'Demo Seller', 'password' => Hash::make('password'), 'role' => PlatformRole::BUSINESS_USER, 'phone_number' => '711000006', 'nida_verified_at' => now()],
        );

        ExchangeRate::query()->updateOrCreate(
            ['base_currency' => 'USD', 'quote_currency' => 'TZS', 'effective_at' => now()->startOfDay()],
            ['rate' => '2650.00000000'],
        );
    }
}
