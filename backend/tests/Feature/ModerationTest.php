<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Disputes\Pages\ViewDispute;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Widgets\MoneyPath;
use App\Filament\Widgets\NeedsAction;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Models\Verification;
use App\Services\DisputeService;
use App\Services\ModerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ModerationService $moderation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->moderation = app(ModerationService::class);
    }

    // ---------- Rules ----------

    /** [starting status, action, expected status] */
    public static function allowedActions(): array
    {
        return [
            'flag an active user' => ['active', 'flag', 'flagged'],
            'unflag a flagged user' => ['flagged', 'unflag', 'active'],
            'suspend an active user' => ['active', 'suspend', 'suspended'],
            'suspend a flagged user' => ['flagged', 'suspend', 'suspended'],
            'unsuspend a suspended user' => ['suspended', 'unsuspend', 'active'],
        ];
    }

    #[DataProvider('allowedActions')]
    public function test_allowed_action_changes_status_and_is_logged(string $from, string $action, string $to): void
    {
        $user = User::factory()->verified()->create(['account_status' => $from]);

        $this->moderation->apply($user, $this->admin, $action, 'test reason');

        $this->assertSame($to, $user->fresh()->account_status);
        $this->assertDatabaseHas('moderation_actions', [
            'user_id' => $user->id, 'admin_id' => $this->admin->id, 'action' => $action, 'reason' => 'test reason',
        ]);
    }

    public static function forbiddenActions(): array
    {
        return [
            'flag a flagged user' => ['flagged', 'flag'],
            'flag a suspended user' => ['suspended', 'flag'],
            'unflag an active user' => ['active', 'unflag'],
            'suspend a suspended user' => ['suspended', 'suspend'],
            'unsuspend an active user' => ['active', 'unsuspend'],
            'unsuspend a flagged user' => ['flagged', 'unsuspend'],
        ];
    }

    #[DataProvider('forbiddenActions')]
    public function test_forbidden_action_is_refused_and_not_logged(string $from, string $action): void
    {
        $user = User::factory()->verified()->create(['account_status' => $from]);

        try {
            $this->moderation->apply($user, $this->admin, $action, 'x');
            $this->fail("{$action} on a {$from} user should be refused.");
        } catch (BusinessRuleException $e) {
            $this->assertSame('INVALID_MODERATION', $e->errorCode);
        }

        $this->assertSame($from, $user->fresh()->account_status);
        $this->assertDatabaseCount('moderation_actions', 0);
    }

    public function test_reason_is_required(): void
    {
        $this->expectExceptionMessage('A reason is required.');
        $this->moderation->apply(User::factory()->create(), $this->admin, 'flag', '   ');
    }

    public function test_only_admin_can_moderate_and_admins_cannot_be_moderated(): void
    {
        $user = User::factory()->verified()->create();

        try {
            $this->moderation->apply($user, User::factory()->verified()->create(), 'suspend', 'x');
            $this->fail('A normal user must not moderate.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('NOT_ALLOWED', $e->errorCode);
        }

        $this->expectExceptionMessage('Admin accounts cannot be moderated here.');
        $this->moderation->apply(User::factory()->admin()->create(), $this->admin, 'suspend', 'x');
    }

    // ---------- What it means in the app ----------

    public function test_flagged_user_can_still_trade_and_others_see_the_warning(): void
    {
        $seller = User::factory()->verified()->withPayout()->create();
        $this->moderation->apply($seller, $this->admin, 'flag', 'Lost a dispute over a fake watch');

        Sanctum::actingAs($seller->fresh());
        $code = $this->postJson('/api/deals', [
            'role' => 'seller', 'title' => 'Rolex', 'category' => 'watch', 'item_condition' => 'good',
            'price' => 30000, 'inspection_days' => 3,
        ])->assertCreated()->json('data.code');

        Sanctum::actingAs(User::factory()->verified()->create());
        $this->getJson("/api/deals/code/{$code}")->assertOk()->assertJsonPath('data.seller.is_flagged', true);
    }

    public function test_suspended_user_is_blocked_then_unsuspended_user_can_trade_again(): void
    {
        $user = User::factory()->verified()->withPayout()->create();
        $deal = ['role' => 'seller', 'title' => 'X-T4', 'category' => 'camera', 'item_condition' => 'good', 'price' => 5000, 'inspection_days' => 3];

        $this->moderation->apply($user, $this->admin, 'suspend', 'Fake listing');
        Sanctum::actingAs($user->fresh());
        $this->postJson('/api/deals', $deal)->assertForbidden()->assertJsonPath('error_code', 'ACCOUNT_SUSPENDED');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('data.account_status', 'suspended'); // can still log in

        $this->moderation->apply($user, $this->admin, 'unsuspend', 'Appeal accepted');
        Sanctum::actingAs($user->fresh());
        $this->postJson('/api/deals', $deal)->assertCreated();
    }

    // ---------- Users page ----------

    public function test_users_pages_render_and_show_history(): void
    {
        $user = User::factory()->verified()->create(['name' => 'Fake Seller']);
        $this->moderation->apply($user, $this->admin, 'flag', 'Suspicious listings');
        $this->actingAs($this->admin);

        $this->get('/admin/users')->assertOk();
        $this->get("/admin/users/{$user->id}")->assertOk()->assertSee('Suspicious listings');
        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$user])
            ->filterTable('account_status', 'flagged')
            ->assertCanSeeTableRecords([$user])
            ->assertCanNotSeeTableRecords([$this->admin]);
    }

    public function test_only_matching_buttons_are_shown(): void
    {
        $this->actingAs($this->admin);

        $active = User::factory()->create();
        Livewire::test(ViewUser::class, ['record' => $active->id])
            ->assertActionVisible('flag')->assertActionVisible('suspend')
            ->assertActionHidden('unflag')->assertActionHidden('unsuspend');

        $suspended = User::factory()->suspended()->create();
        Livewire::test(ViewUser::class, ['record' => $suspended->id])
            ->assertActionVisible('unsuspend')
            ->assertActionHidden('flag')->assertActionHidden('suspend')->assertActionHidden('unflag');

        Livewire::test(ViewUser::class, ['record' => $this->admin->id])
            ->assertActionHidden('flag')->assertActionHidden('suspend');
    }

    public function test_admin_suspends_from_users_page_with_reason(): void
    {
        $user = User::factory()->verified()->create();
        $this->actingAs($this->admin);

        Livewire::test(ViewUser::class, ['record' => $user->id])
            ->callAction('suspend', data: ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);
        $this->assertSame('active', $user->fresh()->account_status);

        Livewire::test(ViewUser::class, ['record' => $user->id])
            ->callAction('suspend', data: ['reason' => 'Multiple fake listings'])
            ->assertHasNoActionErrors();
        $this->assertSame('suspended', $user->fresh()->account_status);
    }

    // ---------- Flag / suspend while resolving a dispute ----------

    private function openDispute(): Dispute
    {
        $this->app->instance(PaymentGateway::class, $gateway = new FakePaymentGateway);
        $deal = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create(['shipped_at' => now(), 'stripe_payment_intent_id' => 'pi_1']);

        return $deal->dispute()->create(['raised_by' => $deal->buyer_id, 'reason' => 'fake', 'description' => 'Not genuine', 'status' => 'open']);
    }

    public function test_admin_suspends_seller_while_refunding(): void
    {
        $dispute = $this->openDispute();
        $this->actingAs($this->admin);

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->callAction('refund', data: [
                'reason' => 'Watch is a replica.',
                'moderate_target' => 'seller',
                'moderate_action' => 'suspend',
            ])
            ->assertHasNoActionErrors();

        $seller = $dispute->deal->seller->fresh();
        $this->assertSame('REFUNDED', $dispute->deal->fresh()->status);
        $this->assertSame('suspended', $seller->account_status);
        $this->assertDatabaseHas('moderation_actions', [
            'user_id' => $seller->id, 'action' => 'suspend', 'dispute_id' => $dispute->id,
            'reason' => "Dispute on deal {$dispute->deal->code}: Watch is a replica.",
        ]);
    }

    public function test_moderation_action_needs_a_choice_when_target_picked(): void
    {
        $dispute = $this->openDispute();
        $this->actingAs($this->admin);

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->callAction('release', data: ['reason' => 'ok', 'moderate_target' => 'buyer', 'moderate_action' => null])
            ->assertHasActionErrors(['moderate_action' => 'required']);

        $this->assertSame('open', $dispute->fresh()->status);
    }

    public function test_invalid_moderation_cancels_the_whole_decision(): void
    {
        $dispute = $this->openDispute();
        $dispute->deal->seller->forceFill(['account_status' => 'suspended'])->save();

        try {
            app(DisputeService::class)->resolve($dispute, $this->admin, 'refund', 'replica',
                ['target' => 'seller', 'action' => 'flag']);
            $this->fail('Flagging a suspended user should fail.');
        } catch (BusinessRuleException $e) {
            $this->assertSame('INVALID_MODERATION', $e->errorCode);
        }

        // Nothing happened: no refund, dispute still open
        $this->assertSame('open', $dispute->fresh()->status);
        $this->assertSame('DISPUTED', $dispute->deal->fresh()->status);
    }

    // ---------- Dashboard ----------

    public function test_dashboard_shows_counts(): void
    {
        Verification::factory()->for(User::factory()->pendingVerification())->create();
        Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['price' => 1000]);
        Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['price' => 500]);
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['price' => 300]);
        User::factory()->flagged()->create();
        $this->actingAs($this->admin);

        $this->get('/admin')->assertOk();
        Livewire::test(MoneyPath::class)
            ->assertSeeInOrder(['Held by Stripe', '1,500.00'])     // FUNDS_HELD + SHIPPED
            ->assertSeeInOrder(['Waiting to ship', '1 deal', '1,000.00'])
            ->assertSeeInOrder(['Payout to send', '1 deal', '300.00']); // completed, seller not paid yet
        Livewire::test(NeedsAction::class)
            ->assertSee('Verifications to review')
            ->assertSee('RM300.00 to transfer by bank')
            ->assertSee('Flagged users');
    }

    public function test_needs_action_only_shows_work_the_role_can_do(): void
    {
        Verification::factory()->for(User::factory()->pendingVerification())->create();
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['price' => 300]);

        $this->actingAs(User::factory()->finance()->create());
        Livewire::test(NeedsAction::class)
            ->assertSee('Seller payouts to send')
            ->assertDontSee('Verifications to review'); // finance cannot review IC

        $this->actingAs(User::factory()->reviewer()->create());
        Livewire::test(NeedsAction::class)
            ->assertSee('Verifications to review')
            ->assertDontSee('Seller payouts to send');  // reviewer cannot move money

        Verification::query()->update(['status' => Verification::STATUS_APPROVED]);
        Livewire::test(NeedsAction::class)->assertSee('Nothing is waiting for you');
    }

    public function test_work_queue_puts_the_longest_wait_first(): void
    {
        $this->travelTo(now()->subDays(3));
        \App\Models\UserReport::create(['reporter_id' => User::factory()->verified()->create()->id, 'reported_user_id' => User::factory()->verified()->create()->id, 'reason' => 'scam', 'description' => 'x']);
        $this->travelBack();
        Verification::factory()->for(User::factory()->pendingVerification())->create(); // just now

        $this->actingAs(User::factory()->reviewer()->create());
        Livewire::test(NeedsAction::class)->assertSeeInOrder(['Open reports', 'Verifications to review']);
    }
}
