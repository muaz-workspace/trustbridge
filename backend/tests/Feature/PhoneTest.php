<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Malaysian mobile numbers: stored as +60123456789, shown as +60 12-345 6789 (App\Support\Phone). */
class PhoneTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_common_way_of_typing_gives_the_same_number(): void
    {
        foreach (['0123456789', '012-345 6789', '60123456789', '+60123456789', '+60 12-345 6789', '123456789'] as $typed) {
            $this->assertSame('+60123456789', Phone::normalize($typed), $typed);
        }
        $this->assertSame('+601123456789', Phone::normalize('011-2345 6789')); // 11-digit 011 numbers
    }

    public function test_not_a_malaysian_mobile_number(): void
    {
        foreach (['12345', '0312345678', '+6512345678', '0123', 'abc', ''] as $typed) {
            $this->assertNull(Phone::normalize($typed), $typed);
        }
    }

    public function test_pretty_format(): void
    {
        $this->assertSame('+60 12-345 6789', Phone::pretty('+60123456789'));
        $this->assertSame('+60 11-2345 6789', Phone::pretty('+601123456789'));
        $this->assertNull(Phone::pretty(null));
    }

    public function test_register_with_a_local_number_saves_plus_60(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Nur Aina', 'email' => 'aina@example.com', 'phone' => '012-345 6789',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('user.phone', '+60123456789')->assertJsonPath('user.phone_display', '+60 12-345 6789');

        $this->postJson('/api/register', [
            'name' => 'X', 'email' => 'x@example.com', 'phone' => '0312345678', // landline
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_the_user_model_always_stores_plus_60(): void
    {
        $this->assertSame('+60198887777', User::factory()->create(['phone' => '0198887777'])->phone);
    }
}
