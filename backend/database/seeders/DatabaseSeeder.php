<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Test accounts for local development and the demo.
 * All passwords are "password". Dummy data only.
 *
 * Run with: php artisan migrate:fresh --seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1 super admin - logs in to the Filament panel at /admin (can do everything)
        User::factory()->admin()->create([
            'name' => 'TrustBridge Admin',
            'email' => 'admin@trustbridge.test',
            'phone' => '+60110000000',
        ]);

        // Staff with limited roles (development / fresh installs only: weak demo password!)
        User::factory()->reviewer()->create(['name' => 'Rina Reviewer', 'email' => 'reviewer@trustbridge.test', 'phone' => '+60110000001']);
        User::factory()->finance()->create(['name' => 'Farid Finance', 'email' => 'finance@trustbridge.test', 'phone' => '+60110000002']);

        // 2 verified users - can create, join and pay for deals
        // (Ali usually plays the seller, Siti the buyer, but roles are per deal.)
        // Both have dummy bank details, so either can be the seller in a deal.
        User::factory()->verified()->withPayout()->create([
            'name' => 'Ali Seller',
            'email' => 'ali@trustbridge.test',
            'payout_account_holder' => 'Ali Seller',
            'phone' => '+60121111111',
        ]);

        User::factory()->verified()->withPayout()->create([
            'name' => 'Siti Buyer',
            'email' => 'siti@trustbridge.test',
            'payout_account_holder' => 'Siti Buyer',
            'phone' => '+60132222222',
        ]);

        // 1 unverified user - must be blocked from creating / joining / paying
        User::factory()->create([
            'name' => 'Abu Unverified',
            'email' => 'abu@trustbridge.test',
            'phone' => '+60143333333',
        ]);
    }
}
