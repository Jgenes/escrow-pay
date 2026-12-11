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
        // providers power the creation wizard and the workflow engine.
        $this->call([
            EscrowTemplateSeeder::class,
            EscrowWorkflowSeeder::class,
            PaymentProviderSeeder::class,
        ]);

        if (! User::query()->where('email', 'test@example.com')->exists()) {
            User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);
        }
    }
}
