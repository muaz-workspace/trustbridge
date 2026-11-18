<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Models\AccountDeletion;
use App\Models\Deal;
use App\Models\User;
use App\Models\Verification;
use App\Services\UserDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin "Delete user": removed / anonymised / blocked (UserDeletionService). */
class UserDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->super = User::factory()->admin()->create();
    }

    private function service(): UserDeletionService
    {
        return app(UserDeletionService::class);
    }

    /** Verified seller with IC files on disk, bank details and a login token. */
    private function userWithIc(): User
    {
        $user = User::factory()->verified()->withPayout()->create(['phone' => '0123456789', 'avatar_path' => 'avatars/x/me.jpg']);
        Verification::factory()->for($user)->create([
            'ic_number' => '900101-14-5678',
            'ic_front_path' => "verifications/{$user->id}/front.jpg",
            'ic_back_path' => "verifications/{$user->id}/back.jpg",
            'face_video_path' => "verifications/{$user->id}/face.mp4",
        ]);
        foreach (["verifications/{$user->id}/front.jpg", "verifications/{$user->id}/back.jpg", "verifications/{$user->id}/face.mp4", 'avatars/x/me.jpg'] as $f) {
            Storage::disk('local')->put($f, 'x');
        }
        $user->createToken('phone');

        return $user;
    }

    public function test_user_without_deals_is_removed_completely(): void
    {
        $user = $this->userWithIc();

        $this->assertSame('removed', $this->service()->delete($user, $this->super, 'Spam account'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('verifications', ['user_id' => $user->id]);
        Storage::disk('local')->assertMissing("verifications/{$user->id}/front.jpg");
        Storage::disk('local')->assertMissing('avatars/x/me.jpg');
        $this->assertDatabaseHas('account_deletions', ['former_user_id' => $user->id, 'method' => 'removed', 'admin_id' => $this->super->id, 'reason' => 'Spam account']);
    }

    public function test_user_with_finished_deals_is_anonymised_and_deals_are_kept(): void
    {
        $user = $this->userWithIc();
        $done = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $user->id, 'seller_id' => $user->id, 'seller_paid_at' => now()]);
        $open = Deal::factory()->create(['creator_id' => $user->id, 'seller_id' => $user->id]); // PENDING_ACCEPTANCE, no money
        $oldEmail = $user->email;
        $this->postJson('/api/login', ['email' => $oldEmail, 'password' => 'password'])->assertOk(); // works before

        $this->assertSame('anonymised', $this->service()->delete($user, $this->super, 'User asked (PDPA request)'));

        $user->refresh();
        $this->assertSame("Deleted user #{$user->id}", $user->name);
        $this->assertNull($user->phone);
        $this->assertNull($user->payout_account_number);
        $this->assertNull($user->avatar_path);
        $this->assertTrue($user->isDeleted());
        $this->assertTrue($user->isSuspended());
        $this->assertSame(0, $user->tokens()->count());                             // logged out everywhere
        $this->assertDatabaseMissing('verifications', ['user_id' => $user->id]);    // IC number gone
        Storage::disk('local')->assertMissing("verifications/{$user->id}/face.mp4");

        $this->assertSame(Deal::STATUS_COMPLETED, $done->fresh()->status);         // financial record kept
        $this->assertSame(Deal::STATUS_CANCELLED, $open->fresh()->status);         // open deal cancelled
        $this->assertDatabaseHas('transaction_events', ['deal_id' => $open->id, 'to_status' => 'CANCELLED', 'actor_id' => $this->super->id]);
        $this->assertDatabaseHas('account_deletions', ['former_user_id' => $user->id, 'method' => 'anonymised', 'deals_kept' => 2, 'deals_cancelled' => 1]);

        // The old email + password can no longer log in
        $this->postJson('/api/login', ['email' => $oldEmail, 'password' => 'password'])->assertStatus(422);
    }

    public function test_blocked_while_a_deal_holds_money(): void
    {
        $user = $this->userWithIc();
        foreach ([Deal::STATUS_FUNDS_HELD, Deal::STATUS_SHIPPED, Deal::STATUS_DISPUTED, Deal::STATUS_PAYMENT_PENDING] as $status) {
            Deal::query()->delete();
            Deal::factory()->withBuyer($status)->create(['creator_id' => $user->id, 'seller_id' => $user->id, 'code' => 'HOLD01']);

            try {
                $this->service()->delete($user, $this->super, 'x');
                $this->fail("Should be blocked at {$status}");
            } catch (BusinessRuleException $e) {
                $this->assertSame('CANNOT_DELETE_USER', $e->errorCode);
                $this->assertStringContainsString('HOLD01', $e->getMessage());
            }
        }
        $this->assertSame($user->name, $user->fresh()->name); // nothing changed
        $this->assertSame(0, AccountDeletion::count());
    }

    public function test_blocked_while_seller_payout_is_pending(): void
    {
        $user = $this->userWithIc();
        Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create(['creator_id' => $user->id, 'seller_id' => $user->id, 'code' => 'PAYME1']);

        $this->expectExceptionMessage('Seller payout not recorded yet for: PAYME1');
        $this->service()->delete($user, $this->super, 'x');
    }

    public function test_only_super_admin_and_never_staff_accounts(): void
    {
        $user = User::factory()->create();

        foreach ([User::factory()->reviewer()->create(), User::factory()->finance()->create()] as $admin) {
            try {
                $this->service()->delete($user, $admin, 'x');
                $this->fail('Only super admins may delete');
            } catch (BusinessRuleException $e) {
                $this->assertSame('NOT_ALLOWED', $e->errorCode);
            }
        }

        $this->expectExceptionMessage('Staff accounts cannot be deleted');
        $this->service()->delete(User::factory()->finance()->create(), $this->super, 'x');
    }

    public function test_admin_page_button(): void
    {
        $user = User::factory()->create();

        // Reviewer and finance do not see the button
        $this->actingAs(User::factory()->reviewer()->create());
        Livewire::test(ViewUser::class, ['record' => $user->id])->assertActionHidden('deleteUser');

        // Super admin: must type DELETE
        $this->actingAs($this->super);
        Livewire::test(ViewUser::class, ['record' => $user->id])
            ->callAction('deleteUser', ['reason' => 'Test account', 'confirm' => 'delete'])
            ->assertHasActionErrors(['confirm']);
        $this->assertDatabaseHas('users', ['id' => $user->id]);

        Livewire::test(ViewUser::class, ['record' => $user->id])
            ->callAction('deleteUser', ['reason' => 'Test account', 'confirm' => 'DELETE'])
            ->assertRedirect('/admin/users');
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
