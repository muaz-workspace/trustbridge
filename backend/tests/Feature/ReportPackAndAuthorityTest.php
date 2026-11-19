<?php

namespace Tests\Feature;

use App\Filament\Resources\AuthorityRequests\Pages\ListAuthorityRequests;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Http\Controllers\Api\ReportPackController;
use App\Models\AuthorityRequest;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\IcAccessLog;
use App\Models\User;
use App\Models\Verification;
use App\Services\AuthorityDisclosureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 1. Police report pack: a party of a disputed / refunded deal gets a PDF with no IC, phone, email or bank details.
 * 2. Authority request: only a super admin, only after recording the official request, every export logged.
 */
class ReportPackAndAuthorityTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private User $buyer;

    private Deal $deal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = User::factory()->verified()->withPayout()->create(['name' => 'Scam Seller', 'phone' => '0129998888']);
        Verification::factory()->for($this->seller)->create(['full_name' => 'Scam Seller Bin Ali', 'ic_number' => '900101-14-5678', 'status' => Verification::STATUS_APPROVED]);
        $this->deal = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create([
            'creator_id' => $this->seller->id, 'seller_id' => $this->seller->id, 'title' => 'Sony A7 III', 'price' => 4500,
        ]);
        $this->buyer = $this->deal->buyer;
        Dispute::create(['deal_id' => $this->deal->id, 'raised_by' => $this->buyer->id, 'reason' => 'not_received', 'description' => 'Box was empty']);
    }

    // ---------- 1. Report pack ----------

    public function test_party_gets_a_report_pack_link_only_when_the_deal_went_wrong(): void
    {
        Sanctum::actingAs($this->buyer);
        $url = $this->getJson("/api/deals/{$this->deal->id}")->assertOk()->json('data.report_pack_url');
        $this->assertNotNull($url);

        $fine = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['seller_id' => $this->seller->id, 'buyer_id' => $this->buyer->id]);
        $this->assertNull($this->getJson("/api/deals/{$fine->id}")->json('data.report_pack_url'));

        $refunded = Deal::factory()->withBuyer(Deal::STATUS_REFUNDED)->create(['seller_id' => $this->seller->id, 'buyer_id' => $this->buyer->id]);
        $this->assertNotNull($this->getJson("/api/deals/{$refunded->id}")->json('data.report_pack_url'));
    }

    public function test_report_pack_shows_the_case_but_no_personal_data_of_the_other_party(): void
    {
        $this->get(ReportPackController::signedUrl($this->deal, $this->buyer))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        // Check the rendered HTML (the PDF is compressed)
        $html = $this->renderPack($this->buyer);
        $this->assertStringContainsString('TB-CASE-'.$this->deal->code, $html);
        $this->assertStringContainsString('Scam Seller', $html);
        $this->assertStringContainsString('TB-USER-'.$this->seller->id, $html);
        $this->assertStringContainsString('Box was empty', $html);
        foreach (['900101-14-5678', '+60129998888', '+60 12-999 8888', '129998888', $this->seller->email, $this->seller->payout_account_number] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    public function test_report_pack_link_only_works_for_its_own_user_and_parties(): void
    {
        $url = ReportPackController::signedUrl($this->deal, $this->buyer);
        $this->get(str_replace("/{$this->buyer->id}?", '/'.User::factory()->create()->id.'?', $url))->assertForbidden(); // tampered: bad signature

        $stranger = User::factory()->create();
        $this->get(ReportPackController::signedUrl($this->deal, $stranger))->assertNotFound(); // signed, but not a party
    }

    // ---------- 2. Authority request ----------

    private function requestData(array $override = []): array
    {
        return array_merge([
            'agency' => 'pdrm_ccid', 'report_number' => 'KL/012345/26', 'request_reference' => 'CCID/IP/2026/77',
            'officer_name' => 'Insp. Aminah', 'officer_id' => 'RF12345', 'received_on' => now()->toDateString(),
            'deal_id' => $this->deal->id, 'confirmed' => true,
        ], $override);
    }

    public function test_super_admin_records_request_downloads_pdf_and_it_is_logged(): void
    {
        $super = User::factory()->admin()->create();
        $this->actingAs($super);

        Livewire::test(ViewUser::class, ['record' => $this->seller->id])
            ->callAction('authorityRequest', data: $this->requestData())
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('TrustBridge-disclosure-KL-012345-26.pdf');

        $request = AuthorityRequest::sole();
        $this->assertSame($this->seller->id, $request->subject_user_id);
        $this->assertSame(1, $request->export_count);
        $this->assertTrue(IcAccessLog::where('action', 'disclosed_to_authority')->where('subject_user_id', $this->seller->id)->where('admin_id', $super->id)->exists());

        // The disclosure really contains the identity (rendered HTML)
        $html = $this->renderDisclosure($request, $super);
        foreach (['900101-14-5678', 'Scam Seller Bin Ali', '+60 12-999 8888', $this->seller->payout_account_number, 'KL/012345/26', 'Insp. Aminah'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_request_details_are_required(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ViewUser::class, ['record' => $this->seller->id])
            ->callAction('authorityRequest', data: $this->requestData(['report_number' => '', 'confirmed' => false]))
            ->assertHasActionErrors(['report_number' => 'required', 'confirmed' => 'accepted']);

        $this->assertSame(0, AuthorityRequest::count());
    }

    public function test_only_super_admin_can_release_data(): void
    {
        foreach ([User::factory()->reviewer()->create(), User::factory()->finance()->create()] as $staff) {
            $this->actingAs($staff);
            Livewire::test(ViewUser::class, ['record' => $this->seller->id])->assertActionHidden('authorityRequest');
            $this->get('/admin/authority-requests')->assertForbidden();

            try {
                app(AuthorityDisclosureService::class)->record($this->seller, $staff, $this->requestData());
                $this->fail('Staff without the gate must be refused.');
            } catch (\App\Exceptions\BusinessRuleException $e) {
                $this->assertSame('NOT_ALLOWED', $e->errorCode);
            }
        }
    }

    public function test_download_again_counts_and_logs_every_export(): void
    {
        $super = User::factory()->admin()->create();
        $request = app(AuthorityDisclosureService::class)->record($this->seller, $super, $this->requestData());
        $this->actingAs($super);

        $this->get('/admin/authority-requests')->assertOk()->assertSee('KL/012345/26');
        Livewire::test(ListAuthorityRequests::class)->callTableAction('downloadAgain', $request)->assertFileDownloaded();
        Livewire::test(ListAuthorityRequests::class)->callTableAction('downloadAgain', $request)->assertFileDownloaded();

        $this->assertSame(2, $request->fresh()->export_count);
        $this->assertSame(2, IcAccessLog::where('action', 'disclosed_to_authority')->count()); // no 5-minute de-duplication
    }

    public function test_deal_must_belong_to_the_user(): void
    {
        $other = Deal::factory()->create();
        $this->expectException(\App\Exceptions\BusinessRuleException::class);
        app(AuthorityDisclosureService::class)->record($this->seller, User::factory()->admin()->create(), $this->requestData(['deal_id' => $other->id]));
    }

    // ---------- helpers: render the Blade views the PDFs are made from ----------

    private function renderPack(User $viewer): string
    {
        $deal = $this->deal->fresh(['seller', 'buyer', 'shipment', 'dispute.evidence', 'events.actor', 'photos']);

        return View::make('pdf.report-pack', [
            'deal' => $deal, 'viewer' => $viewer, 'viewerRole' => 'buyer', 'other' => $deal->seller, 'otherRole' => 'seller',
            'otherRating' => $deal->seller->ratingSummary(), 'myReports' => collect(),
            'caseRef' => ReportPackController::caseReference($deal), 'contact' => 'the admin team',
        ])->render();
    }

    private function renderDisclosure(AuthorityRequest $request, User $admin): string
    {
        $subject = $this->seller->fresh(['verifications.reviewer', 'reportsReceived.reporter', 'moderationActions.admin']);

        return View::make('pdf.authority-disclosure', [
            'request' => $request->fresh(['admin']), 'subject' => $subject, 'verification' => $subject->verifications->first(),
            'icFront' => null, 'icBack' => null, 'deals' => $subject->allDeals()->with(['seller', 'buyer'])->get(),
            'deal' => $request->deal?->load(['seller', 'buyer', 'shipment', 'dispute', 'events.actor']), 'admin' => $admin,
        ])->render();
    }
}
