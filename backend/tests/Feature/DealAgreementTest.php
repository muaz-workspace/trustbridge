<?php

namespace Tests\Feature;

use App\Filament\Resources\Disputes\Pages\ViewDispute;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** During a dispute the parties can tell the admin what they agreed. The admin still decides. */
class DealAgreementTest extends TestCase
{
    use RefreshDatabase;

    private function disputedDeal(): Deal
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_DISPUTED)->create(['shipped_at' => now()]);
        $deal->dispute()->create(['raised_by' => $deal->buyer_id, 'reason' => 'damaged', 'description' => 'Scratched.', 'status' => 'open']);

        return $deal->fresh();
    }

    private function propose(User $user, Deal $deal, string $outcome = 'refund_after_return')
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/deals/{$deal->id}/agreements", ['outcome' => $outcome, 'note' => 'I keep the strap']);
    }

    public function test_one_side_proposes_and_the_other_accepts(): void
    {
        $deal = $this->disputedDeal();
        $this->propose($deal->seller, $deal)->assertOk()
            ->assertJsonPath('data.agreement.status', 'pending')->assertJsonPath('data.agreement.proposed_by_me', true);
        $id = $deal->agreements()->first()->id;

        Sanctum::actingAs($deal->seller);
        $this->postJson("/api/agreements/{$id}/accept")->assertForbidden(); // cannot accept your own proposal

        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/agreements/{$id}/accept")->assertOk()->assertJsonPath('data.agreement.status', 'accepted');

        $this->assertSame(Deal::STATUS_DISPUTED, $deal->fresh()->status); // nothing moved by itself
        $this->assertSame(2, $deal->messages()->whereNull('user_id')->count()); // system lines in the chat
        $this->assertSame(1, $deal->seller->inboxMessages()->where('title', 'Proposal accepted')->count());
    }

    public function test_only_one_pending_proposal_and_decline_or_withdraw(): void
    {
        $deal = $this->disputedDeal();
        $this->propose($deal->seller, $deal)->assertOk();
        $this->propose($deal->buyer, $deal, 'refund')->assertStatus(409)->assertJsonPath('error_code', 'PROPOSAL_PENDING');

        $id = $deal->agreements()->first()->id;
        Sanctum::actingAs($deal->buyer);
        $this->postJson("/api/agreements/{$id}/withdraw")->assertForbidden(); // only the proposer withdraws
        $this->postJson("/api/agreements/{$id}/decline")->assertOk()->assertJsonPath('data.agreement', null);

        $this->propose($deal->buyer, $deal, 'refund')->assertOk();
        Sanctum::actingAs($deal->buyer);
        $this->postJson('/api/agreements/'.$deal->agreements()->latest('id')->first()->id.'/withdraw')->assertOk();
    }

    public function test_agreements_only_during_a_dispute(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create();
        $this->propose($deal->buyer, $deal)->assertStatus(409)->assertJsonPath('error_code', 'NOT_DISPUTED');
    }

    public function test_admin_sees_the_agreement_and_the_reason_is_prefilled(): void
    {
        $deal = $this->disputedDeal();
        $this->propose($deal->seller, $deal, 'refund')->assertOk();
        Sanctum::actingAs($deal->buyer);
        $this->postJson('/api/agreements/'.$deal->agreements()->first()->id.'/accept')->assertOk();

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ViewDispute::class, ['record' => $deal->dispute->id])
            ->assertSee('Both parties agreed: full refund to the buyer')
            ->mountAction('refund')
            ->assertSchemaStateSet(['reason' => 'Both parties agreed in the chat: full refund to the buyer (I keep the strap).']);
        $this->assertSame(Dispute::STATUS_OPEN, $deal->dispute->fresh()->status); // still the admin's click
    }
}
