<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Escrow\PaymentProvider;
use Illuminate\Database\Seeder;

class PaymentProviderSeeder extends Seeder
{
    public function run(): void
    {
        $providers = [
            ['code' => 'sandbox', 'name' => 'Airlipa Sandbox Gateway', 'driver' => 'sandbox', 'capabilities' => ['initiate', 'verify', 'refund', 'webhooks'], 'is_active' => true],
            ['code' => 'pesapal', 'name' => 'Pesapal', 'driver' => 'http', 'capabilities' => ['initiate', 'verify', 'refund', 'webhooks'], 'is_active' => false],
            ['code' => 'selcom', 'name' => 'Selcom', 'driver' => 'http', 'capabilities' => ['initiate', 'verify', 'webhooks'], 'is_active' => false],
            ['code' => 'mpesa', 'name' => 'M-Pesa (Vodacom)', 'driver' => 'http', 'capabilities' => ['initiate', 'verify', 'webhooks'], 'is_active' => false],
            ['code' => 'airtel', 'name' => 'Airtel Money', 'driver' => 'http', 'capabilities' => ['initiate', 'verify', 'webhooks'], 'is_active' => false],
            ['code' => 'tigo', 'name' => 'Tigo Pesa', 'driver' => 'http', 'capabilities' => ['initiate', 'verify', 'webhooks'], 'is_active' => false],
            ['code' => 'bank', 'name' => 'Bank Transfer', 'driver' => 'http', 'capabilities' => ['initiate', 'verify'], 'is_active' => false],
            ['code' => 'stripe', 'name' => 'Stripe (International cards)', 'driver' => 'http', 'capabilities' => ['initiate', 'verify', 'refund', 'webhooks'], 'is_active' => false],
        ];

        foreach ($providers as $provider) {
            PaymentProvider::query()->updateOrCreate(['code' => $provider['code']], $provider);
        }
    }
}
