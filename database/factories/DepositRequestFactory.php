<?php

namespace Database\Factories;

use App\Models\DepositRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<DepositRequest>
 */
class DepositRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'bank_name' => fake()->company().' Bank',
            'account_holder_name' => fake()->name(),
            'amount' => fake()->randomFloat(2, 1, 1000000),
            'transaction_reference' => Str::upper(Str::random(12)),
            'transfer_date' => today(),
            'status' => 'pending',
        ];
    }
}
