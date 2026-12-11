<?php

namespace Database\Factories;

use App\Models\DemoTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DemoTransfer>
 */
class DemoTransferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sender_user_id' => User::factory(),
            'method' => 'mobile_money',
            'provider' => 'mpesa',
            'recipient_phone' => '712345678',
            'amount' => 10000,
            'fee' => 500,
            'status' => 'simulated',
            'reference' => 'DEMO-'.fake()->unique()->uuid(),
        ];
    }
}
