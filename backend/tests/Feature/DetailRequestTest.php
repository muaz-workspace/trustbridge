<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\DetailRequests\Pages\ViewDetailRequest;
use App\Models\Deal;
use App\Models\DetailRequest;
use App\Models\User;
use App\Models\Verification;
use App\Services\DetailRequestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** A user asks the admin for the other party's details: stage 1 name + phone, stage 2 IC (with a police report). */
class DetailRequestTest extends TestCase
{
    use RefreshDatabase;

    private Deal $deal;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::disk('local')->put('verifications/test/front.jpg', 'IC-FRONT');
        $this->deal = Deal::factory()->withBuyer(Deal::STATUS_REFUNDED)->create(['paid_at' => now()->subDays(5)]);
        $this->deal->seller->forceFill(['phone' => '0129998888'])->save();
        Verification::factory()->create([
            'user_id' => $this->deal->seller_id, 'full_name' => 'Scam Seller Bin Ali', 'ic_number' => '900101-14-5678', 'status' => Verification::STATUS_APPROVED,
        ]);
    }

    private function ask(int $stage, array $extra = [])
    {
        Sanctum::actingAs($this->deal->buyer);

        return $this->post("/api/deals/{$this->deal->id}/detail-requests", ['stage' => $stage, 'reason' => 'He sent me a fake watch.'] + $extra, ['Accept' => 'application/json']);
    }

    private function mine()
    {
        Sanctum::actingAs($this->deal->buyer);

        return $this->getJson("/api/deals/{$this->deal->id}/detail-requests");
    }

    public function test_stage_1_released_shows_name_from_the_ic_and_phone_and_tells_the_other_party(): void
    {
        $this->ask(1)->assertCreated();
        $this->mine()->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.details', null);

        app(DetailRequestService::class)->approve(DetailRequest::first(), User::factory()->reviewer()->create(), 'Released for your police report.');

        $this->mine()
            ->assertJsonPath('data.0.details.full_name', 'Scam Seller Bin Ali')
            ->assertJsonPath('data.0.details.phone_display', '+60 12-999 8888')
            ->assertJsonMissingPath('data.0.details.ic_number');
        $this->assertSame(1, $this->deal->seller->inboxMessages()->where('title', 'Your details were shared')->count());
    }

    public function test_stage_2_needs_stage_1_and_a_police_report_and_only_super_releases_it(): void
    {
        $this->ask(2, ['police_report_number' => 'KL/1/26', 'police_report' => UploadedFile::fake()->create('r.pdf', 100, 'application/pdf')])
            ->assertStatus(409)->assertJsonPath('error_code', 'STAGE_1_FIRST');

        $this->ask(1)->assertCreated();
        app(DetailRequestService::class)->approve(DetailRequest::first(), User::factory()->reviewer()->create(), 'ok');

        $this->ask(2)->assertUnprocessable(); // no police report
        $this->ask(2, ['police_report_number' => 'KL/1/26', 'police_report' => UploadedFile::fake()->create('r.pdf', 100, 'application/pdf')])->assertCreated();
        $stage2 = DetailRequest::where('stage', 2)->first();

        try {
            app(DetailRequestService::class)->approve($stage2, User::factory()->reviewer()->create(), 'x');
            $this->fail('A reviewer must not release IC details');
        } catch (BusinessRuleException $e) {
            $this->assertSame(403, $e->status);
        }
        app(DetailRequestService::class)->approve($stage2, $super = User::factory()->admin()->create(), 'Police report checked.');

        $res = $this->mine()->assertJsonPath('data.0.details.ic_number', '900101-14-5678');
        $this->get($res->json('data.0.details.ic_photo_url'))->assertOk();
        $this->assertDatabaseHas('ic_access_logs', ['admin_id' => $super->id, 'subject_user_id' => $this->deal->seller_id, 'action' => 'disclosed_to_user']);
    }

    public function test_only_parties_of_a_paid_deal_and_one_pending_at_a_time(): void
    {
        Sanctum::actingAs(User::factory()->verified()->create());
        $this->postJson("/api/deals/{$this->deal->id}/detail-requests", ['stage' => 1, 'reason' => 'x'])->assertForbidden();

        $unpaid = Deal::factory()->withBuyer(Deal::STATUS_AWAITING_PAYMENT)->create();
        Sanctum::actingAs($unpaid->buyer);
        $this->postJson("/api/deals/{$unpaid->id}/detail-requests", ['stage' => 1, 'reason' => 'x'])->assertStatus(409)->assertJsonPath('error_code', 'NOT_PAID');

        $this->ask(1)->assertCreated();
        $this->ask(1)->assertStatus(409)->assertJsonPath('error_code', 'REQUEST_PENDING');
    }

    public function test_released_details_disappear_after_30_days(): void
    {
        $this->ask(1)->assertCreated();
        app(DetailRequestService::class)->approve(DetailRequest::first(), User::factory()->admin()->create(), 'ok');

        $this->travel(31)->days();
        $this->mine()->assertJsonPath('data.0.status', 'approved')->assertJsonPath('data.0.details', null);
    }

    public function test_rejection_tells_the_requester_why(): void
    {
        $this->ask(1)->assertCreated();
        app(DetailRequestService::class)->reject(DetailRequest::first(), User::factory()->admin()->create(), 'Please make a police report first.');

        $this->mine()->assertJsonPath('data.0.status', 'rejected')->assertJsonPath('data.0.admin_note', 'Please make a police report first.');
        $this->assertSame(1, $this->deal->buyer->inboxMessages()->where('title', 'Details request rejected')->count());
    }

    public function test_admin_page_approves(): void
    {
        $this->ask(1)->assertCreated();
        $this->actingAs(User::factory()->reviewer()->create());
        Livewire::test(ViewDetailRequest::class, ['record' => DetailRequest::first()->id])
            ->assertSee('He sent me a fake watch.')
            ->callAction('approve', data: ['note' => 'Released.'])
            ->assertHasNoActionErrors();
        $this->assertSame('approved', DetailRequest::first()->status);
    }

    public function test_finance_cannot_open_detail_requests(): void
    {
        $this->actingAs(User::factory()->admin('finance')->create());
        $this->assertSame(403, $this->get('/admin/detail-requests')->getStatusCode()); // finance: no personal data
        $this->actingAs(User::factory()->admin('reviewer')->create());
        $this->assertSame(200, $this->get('/admin/detail-requests')->getStatusCode());
    }
}
