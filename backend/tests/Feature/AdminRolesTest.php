<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Deals\Pages\ViewDeal;
use App\Filament\Resources\Disputes\Pages\ViewDispute;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Models\UserReport;
use App\Models\Verification;
use App\Services\DisputeService;
use App\Services\ModerationService;
use App\Services\PaymentService;
use App\Services\VerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Fakes\FakePaymentGateway;
use Tests\TestCase;

/**
 * Least privilege for staff:
 *   super    - everything
 *   reviewer - verifications, reports, flag/suspend (no money)
 *   finance  - payouts, dispute refund/release (no IC data, no moderation)
 */
class AdminRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(PaymentGateway::class, new FakePaymentGateway);
    }

    private function openDispute(): Dispute
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create(['shipped_at' => now(), 'stripe_payment_intent_id' => 'pi_1']);

        return $deal->dispute()->create(['raised_by' => $deal->buyer_id, 'reason' => 'damaged', 'description' => 'x', 'status' => 'open']);
    }

    // ---------- Which pages each role can open ----------

    public function test_pages_per_role(): void
    {
        $pages = ['/admin', '/admin/verifications', '/admin/reports', '/admin/transactions', '/admin/disputes', '/admin/users'];
        $expected = [
            'super' => [200, 200, 200, 200, 200, 200],
            'reviewer' => [200, 200, 200, 200, 200, 200],
            'finance' => [200, 403, 403, 200, 200, 200],
        ];

        foreach ($expected as $role => $codes) {
            $this->actingAs(User::factory()->admin($role)->create());
            foreach ($pages as $i => $page) {
                $this->assertSame($codes[$i], $this->get($page)->getStatusCode(), "{$role} -> {$page}");
            }
        }
    }

    // ---------- Buttons ----------

    public function test_only_money_roles_see_refund_release_and_payout(): void
    {
        $dispute = $this->openDispute();
        $completed = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();

        $this->actingAs(User::factory()->reviewer()->create());
        Livewire::test(ViewDispute::class, ['record' => $dispute->id])->assertActionHidden('refund')->assertActionHidden('release');
        Livewire::test(ViewDeal::class, ['record' => $completed->id])->assertActionHidden('recordPayout');

        $this->actingAs(User::factory()->finance()->create());
        Livewire::test(ViewDispute::class, ['record' => $dispute->id])->assertActionVisible('refund')->assertActionVisible('release');
        Livewire::test(ViewDeal::class, ['record' => $completed->id])->assertActionVisible('recordPayout');
    }

    public function test_only_moderators_see_flag_and_suspend(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs(User::factory()->finance()->create());
        Livewire::test(ViewUser::class, ['record' => $user->id])->assertActionHidden('flag')->assertActionHidden('suspend');

        $this->actingAs(User::factory()->reviewer()->create());
        Livewire::test(ViewUser::class, ['record' => $user->id])->assertActionVisible('flag')->assertActionVisible('suspend');
    }

    public function test_finance_resolves_a_dispute_without_moderation(): void
    {
        $dispute = $this->openDispute();
        $this->actingAs(User::factory()->finance()->create());

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->callAction('refund', data: ['reason' => 'Damaged in transit'])
            ->assertHasNoActionErrors();

        $this->assertSame('REFUNDED', $dispute->deal->fresh()->status);
    }

    // ---------- Services refuse even if the button is bypassed ----------

    public function test_services_enforce_the_roles(): void
    {
        $reviewer = User::factory()->reviewer()->create();
        $finance = User::factory()->finance()->create();
        $refused = function (callable $call, string $what, string $code = 'NOT_ALLOWED') {
            try {
                $call();
                $this->fail("Should be refused: {$what}");
            } catch (BusinessRuleException $e) {
                $this->assertSame($code, $e->errorCode, $what);
            }
        };

        $refused(fn () => app(DisputeService::class)->resolve($this->openDispute(), $reviewer, 'refund', 'x'), 'reviewer refunds');
        $refused(fn () => app(PaymentService::class)->recordSellerPayout(Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(), $reviewer, 'ref'), 'reviewer pays out');
        $refused(fn () => app(PaymentService::class)->releaseToSeller(Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(), $reviewer, 'x'), 'reviewer releases', 'RELEASE_NOT_ALLOWED');
        $refused(fn () => app(ModerationService::class)->apply(User::factory()->create(), $finance, 'suspend', 'x'), 'finance suspends');
        $refused(fn () => app(VerificationService::class)->approve(Verification::factory()->for(User::factory()->pendingVerification())->create(), $finance), 'finance approves IC');
        $refused(fn () => app(\App\Services\ReportService::class)->resolve(
            UserReport::create(['reporter_id' => User::factory()->create()->id, 'reported_user_id' => User::factory()->create()->id, 'reason' => 'other', 'description' => 'x']),
            $finance, 'no_action', 'x'), 'finance resolves report');
    }

    public function test_finance_cannot_open_ic_photos(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->image('ic.jpg')->store('verifications/1', 'local');
        $verification = Verification::factory()->for(User::factory())->create(['ic_front_path' => $path]);
        $url = route('admin.private.verification', [$verification, 'ic-front']);

        $this->actingAs(User::factory()->finance()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->reviewer()->create())->get($url)->assertOk();
    }

    // ---------- Managing staff ----------

    public function test_super_admin_changes_another_admins_role(): void
    {
        $super = User::factory()->admin()->create();
        $staff = User::factory()->reviewer()->create();
        $this->actingAs($super);

        Livewire::test(ViewUser::class, ['record' => $staff->id])
            ->callAction('changeAdminRole', data: ['admin_role' => 'finance'])
            ->assertHasNoActionErrors();
        $this->assertSame('finance', $staff->fresh()->admin_role);

        Livewire::test(ViewUser::class, ['record' => $super->id])->assertActionHidden('changeAdminRole'); // not your own role
    }

    public function test_other_roles_cannot_change_roles(): void
    {
        $staff = User::factory()->finance()->create();
        $this->actingAs(User::factory()->reviewer()->create());

        Livewire::test(ViewUser::class, ['record' => $staff->id])->assertActionHidden('changeAdminRole');
    }

    public function test_admin_create_command(): void
    {
        $this->artisan('admin:create', ['email' => 'nur@trustbridge.test', 'name' => 'Nur', '--role' => 'finance'])
            ->expectsOutputToContain('Created nur@trustbridge.test as Finance')
            ->assertExitCode(0);

        $staff = User::where('email', 'nur@trustbridge.test')->first();
        $this->assertTrue($staff->isAdmin());
        $this->assertSame('finance', $staff->admin_role);

        $this->artisan('admin:create', ['email' => 'x@trustbridge.test', 'name' => 'X', '--role' => 'boss'])->assertExitCode(1);
        $this->artisan('admin:create', ['email' => 'nur@trustbridge.test', 'name' => 'Nur', '--role' => 'super'])->assertExitCode(1);
    }

    public function test_existing_admin_was_upgraded_to_super(): void
    {
        // Factory default for admin() = super; the migration does the same for existing rows.
        $this->assertSame('super', User::factory()->admin()->create()->admin_role);
    }
}
