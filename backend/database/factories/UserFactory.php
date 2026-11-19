<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates fake users for seeders and tests.
 * Default = normal, unverified, active user. Use the states below to change that,
 * e.g. User::factory()->verified()->create().
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+601'.fake()->numerify('########'),
            'password' => static::$password ??= Hash::make('password'),
            'role' => User::ROLE_USER,
            'verification_status' => User::VERIFICATION_UNVERIFIED,
            'account_status' => User::ACCOUNT_ACTIVE,
            'remember_token' => Str::random(10),
        ];
    }

    /** Staff account. Default: super admin (can do everything). */
    public function admin(string $adminRole = User::ADMIN_SUPER): static
    {
        return $this->state(fn () => [
            'role' => User::ROLE_ADMIN,
            'admin_role' => $adminRole,
            'verification_status' => User::VERIFICATION_VERIFIED,
        ]);
    }

    public function reviewer(): static
    {
        return $this->admin(User::ADMIN_REVIEWER);
    }

    public function finance(): static
    {
        return $this->admin(User::ADMIN_FINANCE);
    }

    /** Verified users also get a fresh GPS location, which creating / joining a deal needs. */
    public function verified(): static
    {
        return $this->state(fn () => [
            'verification_status' => User::VERIFICATION_VERIFIED,
            'location_area' => 'Shah Alam, Selangor',
            'location_updated_at' => now(),
        ]);
    }

    /** No GPS location detected (or remove it after verified()). */
    public function withoutLocation(): static
    {
        return $this->state(fn () => ['location_area' => null, 'location_updated_at' => null]);
    }

    public function pendingVerification(): static
    {
        return $this->state(fn () => ['verification_status' => User::VERIFICATION_PENDING]);
    }

    /** Has bank details, so may act as a seller. */
    public function withPayout(): static
    {
        return $this->state(fn (array $attributes) => [
            'payout_bank_name' => 'Maybank',
            'payout_account_holder' => $attributes['name'] ?? 'Test Seller',
            'payout_account_number' => '112233445566',
        ]);
    }

    public function flagged(): static
    {
        return $this->state(fn () => ['account_status' => User::ACCOUNT_FLAGGED]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['account_status' => User::ACCOUNT_SUSPENDED]);
    }
}
