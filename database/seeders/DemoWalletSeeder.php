<?php

namespace Database\Seeders;

use App\Models\DemoWallet;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

class DemoWalletSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::query()->chunkById(100, function (Collection $users): void {
            foreach ($users as $user) {
                DemoWallet::query()->firstOrCreate(
                    ['user_id' => $user->id],
                    ['balance' => 1000000],
                );
            }
        });
    }
}
