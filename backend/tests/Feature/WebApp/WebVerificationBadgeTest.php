<?php

namespace Tests\Feature\WebApp;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// Profile and Verification show the same verification label, never a deal status.
class WebVerificationBadgeTest extends TestCase
{
    use RefreshDatabase;

    public static function statuses(): array
    {
        return [
            'unverified' => ['unverified', 'Not verified'],
            'pending' => ['pending', 'Waiting for review'],
            'verified' => ['verified', 'Verified'],
            'rejected' => ['rejected', 'Rejected'],
        ];
    }

    #[DataProvider('statuses')]
    public function test_badge_shows_the_verification_status(string $status, string $label): void
    {
        $user = User::factory()->create();
        $user->forceFill(['verification_status' => $status])->save();

        foreach (['/app/profile', '/app/verification'] as $page) {
            $this->actingAs($user)->get($page)->assertOk()
                ->assertSee('>'.$label.'</span>', false)
                ->assertDontSee('Pending acceptance');
        }
    }
}
