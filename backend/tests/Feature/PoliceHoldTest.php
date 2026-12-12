<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Disputes\Pages\ViewDispute;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Services\DisputeService;
use App\Services\PoliceHoldService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** Police hold: the admin cannot tell who lied, keeps the money held and waits for both parties' police reports. */
class PoliceHoldTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->admin()->create();
    }

    private function dispute(): Dispute
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create(['shipped_at' => now()]);

        return $deal->dispute()->create(['raised_by' => $deal->buyer_id, 'reason' => 'fake', 'description' => 'Fake.', 'status' => 'open']);
    }

    private function hold(Dispute $dispute): Dispute
    {
        return app(PoliceHoldService::class)->holdForPolice($dispute, $this->admin, 'Please make a police report.');
    }

    private function upload(User $user, Dispute $dispute, string $kind, string $number = 'KAJANG/0123/26')
    {
        Sanctum::actingAs($user);

        return $this->post("/api/disputes/{$dispute->id}/police", [
            'kind' => $kind, 'report_number' => $number, 'file' => UploadedFile::fake()->create('report.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json']);
    }

    public function test_hold_keeps_the_money_and_asks_both_parties(): void
    {
        $dispute = $this->hold($this->dispute());
        $deal = $dispute->deal;

        $this->assertSame(Deal::STATUS_DISPUTED, $deal->fresh()->status); // money stays held, no state change
        $this->assertTrue($dispute->fresh()->isOnPoliceHold());
        foreach ([$deal->buyer, $deal->seller] as $party) {
            $this->assertSame(1, $party->inboxMessages()->where('title', 'Police report needed')->count());
        }
        Sanctum::actingAs($deal->buyer);
        $this->getJson("/api/deals/{$deal->id}")
            ->assertJsonPath('data.available_actions', ['police_upload'])
            ->assertJsonPath('data.dispute.police_hold.note', 'Please make a police report.');
    }

    public function test_both_parties_upload_their_report_then_the_result(): void
    {
        $dispute = $this->hold($this->dispute());
        $deal = $dispute->deal;

        $this->upload($deal->buyer, $dispute, 'result')->assertStatus(409)->assertJsonPath('error_code', 'REPORT_FIRST');
        $this->upload($deal->buyer, $dispute, 'report')->assertOk()->assertJsonPath('data.dispute.police_hold.uploads.0.mine', true);
        $this->upload($deal->seller, $dispute, 'report', 'CHERAS/999/26')->assertOk()
            ->assertJsonPath('data.dispute.police_hold.uploads.0.url', null); // the buyer's file is not shown to the seller
        $this->upload($deal->buyer, $dispute, 'result')->assertOk()->assertJsonPath('data.available_actions', []);
        $this->upload($deal->buyer, $dispute, 'result')->assertStatus(409)->assertJsonPath('error_code', 'ALREADY_UPLOADED');

        $this->assertSame(3, $dispute->policeReports()->count());
        $this->assertSame(1, $deal->seller->inboxMessages()->where('title', 'Police result uploaded')->count());
    }

    public function test_only_parties_upload_and_only_while_on_hold(): void
    {
        $dispute = $this->dispute();
        $this->upload($dispute->deal->buyer, $dispute, 'report')->assertStatus(409)->assertJsonPath('error_code', 'NOT_ON_POLICE_HOLD');

        $this->hold($dispute);
        $this->upload(User::factory()->verified()->create(), $dispute, 'report')->assertForbidden();
        $this->upload($dispute->deal->buyer, $dispute, 'report')->assertOk();
    }

    public function test_reminder_every_14_days_to_whoever_has_no_result(): void
    {
        $dispute = $this->hold($this->dispute());
        $this->upload($dispute->deal->seller, $dispute, 'report')->assertOk();
        $this->upload($dispute->deal->seller, $dispute, 'result')->assertOk();

        $this->travel(13)->days();
        $this->artisan('deals:process-deadlines');
        $this->assertSame(0, $dispute->deal->buyer->inboxMessages()->where('title', 'Upload your police report or result')->count());

        $this->travel(2)->days();
        $this->artisan('deals:process-deadlines');
        $this->artisan('deals:process-deadlines'); // same day again: no second reminder
        $this->assertSame(1, $dispute->deal->buyer->inboxMessages()->where('title', 'Upload your police report or result')->count());
        $this->assertSame(0, $dispute->deal->seller->inboxMessages()->where('title', 'Upload your police report or result')->count()); // seller has the result
    }

    public function test_admin_can_still_decide_and_that_ends_the_hold(): void
    {
        $dispute = $this->hold($this->dispute());
        app(DisputeService::class)->resolve($dispute->fresh(), $this->admin, Dispute::DECISION_RELEASE, 'The police result clears the seller.');

        $this->assertFalse($dispute->fresh()->isOnPoliceHold());
        $this->assertSame(Deal::STATUS_COMPLETED, $dispute->deal->fresh()->status);
    }

    public function test_reviewer_cannot_hold_and_not_twice(): void
    {
        $dispute = $this->dispute();
        try {
            app(PoliceHoldService::class)->holdForPolice($dispute, User::factory()->reviewer()->create(), 'x');
            $this->fail('A reviewer must not hold money');
        } catch (BusinessRuleException $e) {
            $this->assertSame(403, $e->status);
        }
        $this->hold($dispute);
        $this->expectException(BusinessRuleException::class);
        $this->hold($dispute->fresh());
    }

    public function test_admin_page_holds_and_shows_the_uploads(): void
    {
        $dispute = $this->dispute();
        $this->actingAs($this->admin);

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->callAction('police_hold', data: ['note' => 'Both sides, please report to the police.'])
            ->assertHasNoActionErrors();
        $this->upload($dispute->deal->buyer, $dispute, 'report', 'SERDANG/777/26')->assertOk();

        $this->actingAs($this->admin);
        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->assertActionHidden('police_hold')
            ->assertActionVisible('release')
            ->assertSee('SERDANG/777/26')
            ->assertSee('On police hold');
    }
}
