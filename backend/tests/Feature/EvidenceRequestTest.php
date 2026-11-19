<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Disputes\Pages\ViewDispute;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use App\Services\DisputeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** "Ask for more evidence": the admin asks the buyer and/or seller a question before deciding a dispute. */
class EvidenceRequestTest extends TestCase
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

    private function ask(Dispute $dispute, array $parties, string $question = 'Send a photo of the serial number.'): array
    {
        return app(DisputeService::class)->askForEvidence($dispute, $this->admin, $parties, $question);
    }

    public function test_admin_asks_both_sides_and_each_gets_a_notification(): void
    {
        $dispute = $this->dispute();
        $this->ask($dispute, ['buyer', 'seller']);

        $this->assertSame(2, $dispute->evidenceRequests()->count());
        $this->assertSame(1, $dispute->deal->buyer->inboxMessages()->where('title', 'The admin needs more evidence')->count());
        $this->assertSame(1, $dispute->deal->seller->inboxMessages()->where('title', 'The admin needs more evidence')->count());
    }

    public function test_each_side_sees_only_its_own_question_and_an_answer_action(): void
    {
        $dispute = $this->dispute();
        $this->ask($dispute, ['buyer'], 'Buyer: show the serial number.');
        $deal = $dispute->deal;

        Sanctum::actingAs($deal->buyer);
        $this->getJson("/api/deals/{$deal->id}")
            ->assertJsonPath('data.available_actions', ['answer_request'])
            ->assertJsonPath('data.dispute.requests.0.question', 'Buyer: show the serial number.');

        Sanctum::actingAs($deal->seller);
        $this->getJson("/api/deals/{$deal->id}")
            ->assertJsonPath('data.available_actions', ['respond']) // the seller was not asked
            ->assertJsonCount(0, 'data.dispute.requests');
    }

    public function test_the_asked_party_answers_with_photos_once(): void
    {
        $dispute = $this->dispute();
        [$request] = $this->ask($dispute, ['buyer']);
        Sanctum::actingAs($dispute->deal->buyer);

        $this->post("/api/evidence-requests/{$request->id}/answer", [
            'answer' => 'Here is the serial: ABC123.',
            'evidence' => [UploadedFile::fake()->image('serial.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.dispute.requests.0.answer', 'Here is the serial: ABC123.')
            ->assertJsonPath('data.available_actions', []);

        $this->assertNotNull($request->fresh()->answered_at);
        $this->assertSame(1, $dispute->evidence()->where('user_id', $dispute->deal->buyer_id)->count());

        $this->post("/api/evidence-requests/{$request->id}/answer", ['answer' => 'Again'], ['Accept' => 'application/json'])
            ->assertStatus(409)->assertJsonPath('error_code', 'ALREADY_ANSWERED');
    }

    public function test_only_the_asked_party_can_answer(): void
    {
        $dispute = $this->dispute();
        [$request] = $this->ask($dispute, ['buyer']);

        Sanctum::actingAs($dispute->deal->seller);
        $this->post("/api/evidence-requests/{$request->id}/answer", ['answer' => 'Not mine'], ['Accept' => 'application/json'])
            ->assertForbidden();
        $this->assertNull($request->fresh()->answered_at);
    }

    public function test_no_questions_or_answers_after_the_decision(): void
    {
        $dispute = $this->dispute();
        [$request] = $this->ask($dispute, ['buyer']);
        $dispute->forceFill(['status' => 'resolved', 'decision' => 'release'])->save();

        Sanctum::actingAs($dispute->deal->buyer);
        $this->post("/api/evidence-requests/{$request->id}/answer", ['answer' => 'Late'], ['Accept' => 'application/json'])->assertStatus(409);

        $this->expectException(BusinessRuleException::class);
        $this->ask($dispute->fresh(), ['seller']);
    }

    public function test_reviewer_cannot_ask(): void
    {
        $this->expectException(BusinessRuleException::class);
        app(DisputeService::class)->askForEvidence($this->dispute(), User::factory()->reviewer()->create(), ['buyer'], 'x');
    }

    public function test_admin_page_asks_and_shows_the_answer(): void
    {
        $dispute = $this->dispute();
        $this->actingAs($this->admin);

        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->callAction('ask_evidence', data: ['parties' => ['seller'], 'question' => 'Photo of the item before packing?'])
            ->assertHasNoActionErrors();
        $request = $dispute->evidenceRequests()->first();
        $this->assertSame('seller', $request->party);

        app(DisputeService::class)->answerRequest($request, $dispute->deal->seller, 'Attached, taken the day I shipped it.');
        Livewire::test(ViewDispute::class, ['record' => $dispute->id])
            ->assertSee('Photo of the item before packing?')
            ->assertSee('Attached, taken the day I shipped it.');
    }
}
