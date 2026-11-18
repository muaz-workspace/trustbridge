<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Verifications\Pages\ListVerifications;
use App\Models\IcAccessLog;
use App\Models\User;
use App\Models\Verification;
use App\Services\UserDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * IC number protection (PDPA):
 *   - stored encrypted, readable only through the app (APP_KEY)
 *   - searchable by full IC number through a hash
 *   - masked in admin lists, full only on detail pages
 *   - every admin view of IC data is logged; only super admins can read the log
 */
class IcProtectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Verification $verification;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->verified()->create(['name' => 'Ali Bin Abu']);
        $this->verification = Verification::factory()->for($this->user)->create([
            'ic_number' => '900101-14-5678', 'status' => Verification::STATUS_APPROVED,
        ]);
    }

    public function test_ic_number_is_encrypted_in_the_database_but_readable_in_the_app(): void
    {
        $raw = DB::table('verifications')->where('id', $this->verification->id)->value('ic_number');

        $this->assertStringNotContainsString('900101', $raw);       // a database dump shows random text
        $this->assertStringNotContainsString('5678', $raw);
        $this->assertSame('900101-14-5678', $this->verification->fresh()->ic_number); // the app decrypts it
        $this->assertSame(Verification::icHash('900101145678'), $this->verification->fresh()->ic_number_hash);
    }

    public function test_hash_ignores_dashes_and_follows_ic_changes(): void
    {
        $this->assertSame(Verification::icHash('900101-14-5678'), Verification::icHash('900101145678'));
        $this->assertNotSame(Verification::icHash('900101-14-5678'), Verification::icHash('900101-14-5679'));

        $this->verification->update(['ic_number' => '010203-10-1111']);
        $this->assertSame(1, Verification::whereIcNumber('010203101111')->count());
        $this->assertSame(0, Verification::whereIcNumber('900101-14-5678')->count());
    }

    public function test_admin_lists_mask_the_ic_but_search_by_full_number_works(): void
    {
        $other = User::factory()->create(['name' => 'Someone Else']);
        Verification::factory()->for($other)->create(['ic_number' => '880202-08-1234']);
        $this->actingAs(User::factory()->reviewer()->create());

        $this->get('/admin/users')->assertOk()->assertSee('******-**-5678')->assertDontSee('900101-14-5678');

        Livewire::test(ListUsers::class)
            ->searchTable('900101145678') // without dashes works too
            ->assertCanSeeTableRecords([$this->user])
            ->assertCanNotSeeTableRecords([$other]);

        Livewire::test(ListVerifications::class)
            ->filterTable('status', null)
            ->searchTable('880202-08-1234')
            ->assertCanSeeTableRecords([Verification::where('user_id', $other->id)->first()])
            ->assertCanNotSeeTableRecords([$this->verification]);
    }

    public function test_opening_ic_pages_and_files_is_logged_once_per_five_minutes(): void
    {
        Storage::fake('local');
        $this->verification->update(['ic_front_path' => UploadedFile::fake()->image('ic.jpg')->store('verifications/1', 'local')]);
        $reviewer = User::factory()->reviewer()->create();
        $this->actingAs($reviewer);

        $this->get("/admin/users/{$this->user->id}")->assertOk();
        $this->get("/admin/users/{$this->user->id}")->assertOk();                 // refresh: not logged again
        $this->get("/admin/verifications/{$this->verification->id}")->assertOk()->assertSee('900101-14-5678');
        $this->get(route('admin.private.verification', [$this->verification, 'ic-front']))->assertOk();

        $this->assertSame(
            ['viewed_user_identity', 'viewed_verification', 'opened_ic_front'],
            IcAccessLog::orderBy('id')->pluck('action')->all(),
        );
        $this->assertTrue(IcAccessLog::where('admin_id', $reviewer->id)->where('subject_user_id', $this->user->id)->count() === 3);

        $this->travel(6)->minutes();
        $this->get("/admin/users/{$this->user->id}")->assertOk();                 // later: a new visit is logged
        $this->assertSame(4, IcAccessLog::count());
    }

    public function test_staff_who_cannot_see_ic_are_not_logged(): void
    {
        $this->actingAs(User::factory()->finance()->create())->get("/admin/users/{$this->user->id}")->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get('/admin/users/'.User::factory()->create()->id)->assertOk(); // no IC submitted

        $this->assertSame(0, IcAccessLog::count());
    }

    public function test_only_super_admin_can_open_the_log_and_it_survives_user_deletion(): void
    {
        $super = User::factory()->admin()->create();
        $this->actingAs($super)->get("/admin/users/{$this->user->id}")->assertOk();

        $this->actingAs(User::factory()->reviewer()->create())->get('/admin/ic-access-log')->assertForbidden();
        $this->actingAs(User::factory()->finance()->create())->get('/admin/ic-access-log')->assertForbidden();
        $this->actingAs($super)->get('/admin/ic-access-log')->assertOk()->assertSee('Ali Bin Abu');

        app(UserDeletionService::class)->delete($this->user, $super, 'Test');  // no deals: removed completely

        $this->assertDatabaseMissing('users', ['id' => $this->user->id]);
        $this->assertSame(1, IcAccessLog::where('subject_user_id', $this->user->id)->count()); // log kept
        $this->actingAs($super)->get('/admin/ic-access-log')->assertOk()->assertSee('Former user #'.$this->user->id);
    }

    public function test_review_page_warns_when_the_same_ic_is_on_another_account(): void
    {
        $twin = User::factory()->create(['name' => 'Copy Cat']);
        Verification::factory()->for($twin)->create(['ic_number' => '900101145678']);

        $this->actingAs(User::factory()->reviewer()->create())
            ->get("/admin/verifications/{$this->verification->id}")
            ->assertOk()
            ->assertSee('Copy Cat');
    }
}
