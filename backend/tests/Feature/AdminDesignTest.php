<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Models\UserReport;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every admin page has the header line with pills and numbers (App\Filament\Support\Hero)
 * and loads the theme (filament/theme.blade.php).
 */
class AdminDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_admin_page_has_the_header_numbers(): void
    {
        $user = User::factory()->verified()->create(['name' => 'Ali Bin Abu']);
        $verification = Verification::factory()->for($user)->create(['full_name' => 'Ali Bin Abu']);
        $deal = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create(['title' => 'Sony A7 III', 'price' => 4500]);
        $dispute = Dispute::create(['deal_id' => $deal->id, 'raised_by' => $deal->buyer_id, 'reason' => 'damaged', 'description' => 'Cracked']);
        $report = UserReport::create(['reporter_id' => $deal->buyer_id, 'reported_user_id' => $user->id, 'reason' => 'scam', 'description' => 'x']);

        $this->actingAs(User::factory()->admin()->create());

        $pages = [
            '/admin/verifications' => 'Waiting for review',
            '/admin/transactions' => 'held by Stripe',
            '/admin/disputes' => 'Refunded to buyer',
            '/admin/users' => 'Suspended',
            '/admin/reports' => 'Resolved',
            '/admin/ic-access-log' => 'Last 7 days',
            "/admin/users/{$user->id}" => 'Deals as seller',
            "/admin/verifications/{$verification->id}" => 'Attempt',
            "/admin/transactions/{$deal->id}" => 'RM4,500.00',
            "/admin/disputes/{$dispute->id}" => 'Held by Stripe',
            "/admin/reports/{$report->id}" => 'Their account now',
        ];

        foreach ($pages as $url => $text) {
            $this->get($url)->assertOk()
                ->assertSee('tb-ph-stats', false) // the numbers row under the page title
                ->assertSee('--tb-accent', false) // theme CSS is loaded
                ->assertDontSee('linear-gradient', false) // flat theme: no gradients
                ->assertSee($text);
        }
    }

    public function test_each_staff_role_has_its_own_colour_and_dashboard_numbers(): void
    {
        $cases = [
            User::ADMIN_SUPER => ['#1D4ED8', 'Super admin', 'Held by Stripe'],
            User::ADMIN_REVIEWER => ['#6D28D9', 'Reviewer', 'Waiting for IC check'],
            User::ADMIN_FINANCE => ['#047857', 'Finance', 'this month'],
        ];

        foreach ($cases as $role => [$colour, $tag, $stat]) {
            $this->actingAs(User::factory()->admin()->create(['admin_role' => $role]));

            $this->get('/admin')->assertOk()
                ->assertSee('--tb-accent: '.$colour, false)
                ->assertSee('<span class="tb-brand-tag">'.$tag.'</span>', false);

            \Livewire\Livewire::test(\App\Filament\Widgets\MoneyPath::class)->assertSee($stat);
        }

        // the reviewer has no money access, so the dashboard shows the user path, not the money path
        $this->actingAs(User::factory()->admin()->create(['admin_role' => User::ADMIN_REVIEWER]));
        \Livewire\Livewire::test(\App\Filament\Widgets\MoneyPath::class)->assertDontSee('Held by Stripe');
    }
}
