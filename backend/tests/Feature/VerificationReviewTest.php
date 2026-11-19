<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Verifications\Pages\ListVerifications;
use App\Filament\Resources\Verifications\Pages\ViewVerification;
use App\Models\User;
use App\Models\Verification;
use App\Services\VerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Admin side: VerificationService approve / reject, the Filament page,
 * and who may open the private IC / video files.
 */
class VerificationReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    private function pendingVerification(): Verification
    {
        $user = User::factory()->pendingVerification()->create();

        return Verification::factory()->for($user)->create();
    }

    // ---------- Service ----------

    public function test_approve_makes_user_verified(): void
    {
        $verification = $this->pendingVerification();

        app(VerificationService::class)->approve($verification, $this->admin);

        $verification->refresh();
        $this->assertSame('approved', $verification->status);
        $this->assertSame($this->admin->id, $verification->reviewed_by);
        $this->assertNotNull($verification->reviewed_at);
        $this->assertSame('verified', $verification->user->verification_status);
    }

    public function test_reject_saves_reason_and_marks_user_rejected(): void
    {
        $verification = $this->pendingVerification();

        app(VerificationService::class)->reject($verification, $this->admin, 'Face does not match IC');

        $verification->refresh();
        $this->assertSame('rejected', $verification->status);
        $this->assertSame('Face does not match IC', $verification->reject_reason);
        $this->assertSame('rejected', $verification->user->verification_status);
    }

    public function test_cannot_review_twice(): void
    {
        $verification = $this->pendingVerification();
        $service = app(VerificationService::class);
        $service->approve($verification, $this->admin);

        $this->expectException(BusinessRuleException::class);
        $service->reject($verification, $this->admin, 'changed my mind');
    }

    public function test_non_admin_cannot_review(): void
    {
        $verification = $this->pendingVerification();

        $this->expectException(BusinessRuleException::class);
        app(VerificationService::class)->approve($verification, User::factory()->verified()->create());
    }

    // ---------- Filament panel ----------

    public function test_only_admin_can_open_admin_panel(): void
    {
        $this->actingAs($this->admin)->get('/admin/verifications')->assertOk();
        $this->actingAs(User::factory()->verified()->create())->get('/admin/verifications')->assertForbidden();
    }

    public function test_list_shows_pending_requests(): void
    {
        $pending = $this->pendingVerification();
        $this->actingAs($this->admin);

        Livewire::test(ListVerifications::class)->assertCanSeeTableRecords([$pending]);
    }

    public function test_review_page_shows_the_ic_photo_check(): void
    {
        $this->actingAs($this->admin);

        $mismatch = $this->pendingVerification();
        $mismatch->forceFill(['ic_photo_number' => '880202-10-5555', 'ic_photo_check' => 'mismatch'])->save();
        Livewire::test(ViewVerification::class, ['record' => $mismatch->id])
            ->assertSee('Does NOT match: photo shows 880202-10-5555');

        $blurry = $this->pendingVerification();
        $blurry->forceFill(['ic_photo_check' => 'unreadable', 'ic_photo_problem' => 'blurry'])->save();
        Livewire::test(ViewVerification::class, ['record' => $blurry->id])
            ->assertSee('Could not be read (photo blurry)');
    }

    public function test_admin_approves_from_view_page(): void
    {
        $verification = $this->pendingVerification();
        $this->actingAs($this->admin);

        Livewire::test(ViewVerification::class, ['record' => $verification->id])
            ->callAction('approve')
            ->assertHasNoActionErrors();

        $this->assertSame('verified', $verification->user->fresh()->verification_status);
    }

    public function test_admin_must_give_reason_to_reject(): void
    {
        $verification = $this->pendingVerification();
        $this->actingAs($this->admin);

        Livewire::test(ViewVerification::class, ['record' => $verification->id])
            ->callAction('reject', data: ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        Livewire::test(ViewVerification::class, ['record' => $verification->id])
            ->callAction('reject', data: ['reason' => 'IC is blurry'])
            ->assertHasNoActionErrors();

        $this->assertSame('rejected', $verification->fresh()->status);
    }

    public function test_quick_reasons_fill_the_reject_text_which_can_still_be_edited(): void
    {
        $verification = $this->pendingVerification();
        $this->actingAs($this->admin);
        $t = \App\Support\ReasonTemplates::VERIFICATION_REJECT;

        Livewire::test(ViewVerification::class, ['record' => $verification->id])
            ->mountAction('reject')
            ->fillForm(['templates' => ['face_unclear', 'blurry']])
            ->assertSchemaStateSet(['reason' => $t['blurry'][1]."\n".$t['face_unclear'][1]]) // listed order, one per line
            ->fillForm(['reason' => $t['blurry'][1].' Your IC back photo is fine.'])        // admin edits the text
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame($t['blurry'][1].' Your IC back photo is fine.', $verification->fresh()->reject_reason);
    }

    // ---------- Private files ----------

    public function test_only_admin_can_open_private_files(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->image('front.jpg')->store('verifications/1', 'local');
        $verification = Verification::factory()->for(User::factory())->create(['ic_front_path' => $path]);
        $url = route('admin.private.verification', [$verification, 'ic-front']);

        $this->get($url)->assertRedirect(route('filament.admin.auth.login'));                         // guest
        $this->actingAs($verification->user)->get($url)->assertForbidden();                            // normal user
        $this->actingAs($this->admin)->get($url)->assertOk();                                          // admin
    }
}
