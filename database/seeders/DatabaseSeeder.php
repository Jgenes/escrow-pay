<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Escrow catalog: industry templates, workflow rules and payment
        // providers. Each seeder is idempotent, so `php artisan db:seed`
        // can run repeatedly without duplicating anything.
        $this->call([
            EscrowTemplateSeeder::class,
            EscrowWorkflowSeeder::class,
            PaymentProviderSeeder::class,
        ]);

        User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => bcrypt('password')],
        );
    }
}
