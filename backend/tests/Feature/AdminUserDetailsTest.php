<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\User;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin > Users > (user): every detail, but least privilege still applies.
 *   IC number / IC photos / face video -> super + reviewer only (never finance)
 *   full bank account number           -> super + finance only (reviewer sees it masked)
 */
class AdminUserDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->verified()->withPayout()->create(['phone' => '0123456789']);
        Verification::factory()->for($this->user)->create([
            'full_name' => 'Ali Bin Abu', 'ic_number' => '900101-14-5678', 'status' => Verification::STATUS_APPROVED,
        ]);
        Deal::factory()->create(['creator_id' => $this->user->id, 'seller_id' => $this->user->id, 'code' => 'SEL001', 'title' => 'Sony A7 III']);
    }

    private function page(User $admin)
    {
        return $this->actingAs($admin)->get("/admin/users/{$this->user->id}")->assertOk();
    }

    public function test_super_admin_sees_everything(): void
    {
        $this->page(User::factory()->admin()->create())
            ->assertSee('900101-14-5678')                                              // IC number
            ->assertSee(route('admin.private.verification', [$this->user->latestVerification, 'ic-front']), false)
            ->assertSee('112233445566')                                                // full bank account
            ->assertSee('+60 12-345 6789') // shown in the +60 format
            ->assertSee('SEL001')                                                      // deals tab
            ->assertSee('Sony A7 III');
    }

    public function test_reviewer_sees_ic_but_bank_number_masked(): void
    {
        $this->page(User::factory()->reviewer()->create())
            ->assertSee('900101-14-5678')
            ->assertSee('Ali Bin Abu')
            ->assertDontSee('112233445566')
            ->assertSee('********5566');
    }

    public function test_finance_sees_bank_details_but_no_ic_data(): void
    {
        $this->page(User::factory()->finance()->create())
            ->assertDontSee('900101-14-5678')
            ->assertDontSee('Ali Bin Abu')
            ->assertDontSee('/ic-front', false)
            ->assertSee('112233445566');
    }

    public function test_user_without_ic_submission_still_opens(): void
    {
        $plain = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get("/admin/users/{$plain->id}")
            ->assertOk()
            ->assertSee('has not submitted IC verification yet');
    }

    public function test_reviewer_can_search_users_by_ic_number_but_finance_cannot(): void
    {
        $other = User::factory()->create(['name' => 'Someone Else']);

        $this->actingAs(User::factory()->reviewer()->create());
        \Livewire\Livewire::test(\App\Filament\Resources\Users\Pages\ListUsers::class)
            ->searchTable('900101-14-5678')
            ->assertCanSeeTableRecords([$this->user])
            ->assertCanNotSeeTableRecords([$other]);

        $this->actingAs(User::factory()->finance()->create());
        \Livewire\Livewire::test(\App\Filament\Resources\Users\Pages\ListUsers::class)
            ->assertTableColumnHidden('latestVerification.ic_number')
            ->searchTable('900101-14-5678')          // hidden column is not searched: IC number finds nobody
            ->assertCanNotSeeTableRecords([$this->user]);
    }
}
