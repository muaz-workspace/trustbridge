<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\Dispute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** App side of Step 6: seller ships, buyer raises a dispute, seller responds. */
class ShipAndDisputeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function shippedDeal(array $attributes = []): Deal
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create(['shipped_at' => now()] + $attributes);
        $deal->shipment()->create(['courier' => 'J&T', 'tracking_number' => 'JT1', 'shipped_at' => $deal->shipped_at]);

        return $this->giveUnboxingVideo($deal);
    }

    private function disputedDeal(): Deal
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);
        $this->post("/api/deals/{$deal->id}/dispute", [
            'reason' => 'damaged', 'description' => 'Lens is cracked.',
        ], ['Accept' => 'application/json'])->assertOk();

        return $deal->fresh();
    }

    // ---------- Ship ----------

    public function test_seller_ships_after_payment(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create(['inspection_days' => 3]);
        Sanctum::actingAs($deal->seller);

        $this->post("/api/deals/{$deal->id}/ship", [
            'courier' => 'Pos Laju',
            'tracking_number' => 'EP123456789MY',
            'proof_photo' => UploadedFile::fake()->image('receipt.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'SHIPPED')
            ->assertJsonPath('data.shipment.courier', 'Pos Laju')
            ->assertJsonPath('data.shipment.tracking_number', 'EP123456789MY')
            ->assertJsonPath('data.available_actions', []); // seller waits now

        $deal->refresh();
        $this->assertNotNull($deal->shipped_at);
        Storage::disk('local')->assertExists($deal->shipment->proof_photo_path);
        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'to_status' => 'SHIPPED', 'note' => 'Shipped with Pos Laju, tracking EP123456789MY',
        ]);

        // Buyer must first record the unboxing video (then confirm + dispute), and sees when the inspection period ends
        Sanctum::actingAs($deal->buyer);
        $this->getJson("/api/deals/{$deal->id}")
            ->assertJsonPath('data.available_actions', ['record_unboxing'])
            ->assertJsonPath('data.inspection_ends_at', $deal->shipped_at->copy()->addDays(3)->toJSON());
    }

    public function test_buyer_cannot_ship(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create();
        Sanctum::actingAs($deal->buyer);

        $this->post("/api/deals/{$deal->id}/ship", [
            'courier' => 'J&T', 'tracking_number' => 'X1', 'proof_photo' => UploadedFile::fake()->image('a.jpg'),
        ], ['Accept' => 'application/json'])->assertForbidden()->assertJsonPath('error_code', 'NOT_THE_SELLER');

        $this->assertSame('FUNDS_HELD', $deal->fresh()->status);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_cannot_ship_before_payment(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_AWAITING_PAYMENT)->create();
        Sanctum::actingAs($deal->seller);

        $this->post("/api/deals/{$deal->id}/ship", [
            'courier' => 'J&T', 'tracking_number' => 'X1', 'proof_photo' => UploadedFile::fake()->image('a.jpg'),
        ], ['Accept' => 'application/json'])->assertStatus(409)->assertJsonPath('error_code', 'NOT_FUNDS_HELD');
    }

    public function test_seller_can_record_the_serial_number_when_shipping(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create();
        Sanctum::actingAs($deal->seller);

        $this->post("/api/deals/{$deal->id}/ship", [
            'courier' => 'J&T',
            'tracking_number' => 'JT123',
            'proof_photo' => UploadedFile::fake()->image('receipt.jpg'),
            'serial_number' => ' c02xk1abjg5h ',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.shipment.serial_number', 'C02XK1ABJG5H'); // trimmed, upper case

        $this->assertDatabaseHas('transaction_events', [
            'deal_id' => $deal->id, 'note' => 'Shipped with J&T, tracking JT123, serial C02XK1ABJG5H',
        ]);
        // The buyer sees the same number on the deal
        Sanctum::actingAs($deal->buyer);
        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.shipment.serial_number', 'C02XK1ABJG5H');
    }

    public function test_serial_number_is_optional_and_checked(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create();
        Sanctum::actingAs($deal->seller);

        $this->post("/api/deals/{$deal->id}/ship", [
            'courier' => 'J&T', 'tracking_number' => 'JT1', 'proof_photo' => UploadedFile::fake()->image('r.jpg'),
            'serial_number' => '<script>',
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('serial_number');

        $this->post("/api/deals/{$deal->id}/ship", [
            'courier' => 'J&T', 'tracking_number' => 'JT1', 'proof_photo' => UploadedFile::fake()->image('r.jpg'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.shipment.serial_number', null);
    }

    public function test_ship_validation(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create();
        Sanctum::actingAs($deal->seller);

        $this->postJson("/api/deals/{$deal->id}/ship", ['tracking_number' => 'has spaces!'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['courier', 'tracking_number', 'proof_photo']);
    }

    // ---------- Raise dispute ----------

    public function test_buyer_raises_dispute_with_evidence(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);

        $this->post("/api/deals/{$deal->id}/dispute", [
            'reason' => 'not_as_described',
            'description' => 'Shutter count is 80k, not 12k.',
            'evidence' => [UploadedFile::fake()->image('1.jpg'), UploadedFile::fake()->image('2.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', 'DISPUTED')
            ->assertJsonPath('data.dispute.status', 'open')
            ->assertJsonPath('data.dispute.reason', 'not_as_described')
            ->assertJsonCount(2, 'data.dispute.evidence')
            ->assertJsonPath('data.dispute.evidence.0.from', 'buyer')
            ->assertJsonPath('data.available_actions', []); // buyer waits for the admin

        $this->assertDatabaseHas('disputes', ['deal_id' => $deal->id, 'raised_by' => $deal->buyer_id, 'status' => 'open']);

        // Seller now sees "respond"
        Sanctum::actingAs($deal->seller);
        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.available_actions', ['respond']);
    }

    public function test_seller_cannot_raise_dispute(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->seller);

        $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'other', 'description' => 'x'])
            ->assertForbidden()->assertJsonPath('error_code', 'NOT_THE_BUYER');
    }

    public function test_cannot_dispute_after_inspection_period(): void
    {
        $deal = $this->shippedDeal(['inspection_days' => 3]);
        Sanctum::actingAs($deal->buyer);
        $this->travel(4)->days();

        $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'damaged', 'description' => 'late'])
            ->assertStatus(409)->assertJsonPath('error_code', 'INSPECTION_PERIOD_OVER');

        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.available_actions', ['confirm']);
        $this->assertSame('SHIPPED', $deal->fresh()->status);
    }

    public function test_cannot_dispute_before_shipping(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create();
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/dispute", ['reason' => 'damaged', 'description' => 'x'])
            ->assertStatus(409)->assertJsonPath('error_code', 'NOT_SHIPPED');
    }

    public function test_dispute_validation(): void
    {
        $deal = $this->shippedDeal();
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/deals/{$deal->id}/dispute", [
            'reason' => 'changed_my_mind',
            'evidence' => array_fill(0, 6, UploadedFile::fake()->image('x.jpg')),
        ])->assertUnprocessable()->assertJsonValidationErrors(['reason', 'description', 'evidence']);
    }

    // ---------- Seller responds ----------

    public function test_seller_responds_once_with_evidence(): void
    {
        $deal = $this->disputedDeal();
        Sanctum::actingAs($deal->seller);

        $this->post("/api/disputes/{$deal->dispute->id}/respond", [
            'response' => 'It was perfect when packed, see video stills.',
            'evidence' => [UploadedFile::fake()->image('packing.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.dispute.seller_response', 'It was perfect when packed, see video stills.')
            ->assertJsonPath('data.dispute.evidence.0.from', 'seller')
            ->assertJsonPath('data.available_actions', []);

        $this->postJson("/api/disputes/{$deal->dispute->id}/respond", ['response' => 'again'])
            ->assertStatus(409)->assertJsonPath('error_code', 'ALREADY_RESPONDED');

        $this->assertSame('DISPUTED', $deal->fresh()->status); // responding does not change the status
    }

    public function test_buyer_cannot_respond_as_seller(): void
    {
        $deal = $this->disputedDeal();
        Sanctum::actingAs($deal->buyer);

        $this->postJson("/api/disputes/{$deal->dispute->id}/respond", ['response' => 'x'])
            ->assertForbidden()->assertJsonPath('error_code', 'NOT_THE_SELLER');
    }

    public function test_cannot_respond_to_resolved_dispute(): void
    {
        $deal = $this->disputedDeal();
        $deal->dispute->forceFill(['status' => Dispute::STATUS_RESOLVED])->save();
        Sanctum::actingAs($deal->seller);

        $this->postJson("/api/disputes/{$deal->dispute->id}/respond", ['response' => 'x'])
            ->assertStatus(409)->assertJsonPath('error_code', 'DISPUTE_RESOLVED');
    }

    // ---------- Files ----------

    public function test_shipment_and_evidence_links_are_signed(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create();
        Sanctum::actingAs($deal->seller);
        $proofUrl = $this->post("/api/deals/{$deal->id}/ship", [
            'courier' => 'J&T', 'tracking_number' => 'JT9', 'proof_photo' => UploadedFile::fake()->image('p.jpg'),
        ], ['Accept' => 'application/json'])->json('data.shipment.proof_photo_url');

        $this->giveUnboxingVideo($deal);
        Sanctum::actingAs($deal->buyer);
        $evidenceUrl = $this->post("/api/deals/{$deal->id}/dispute", [
            'reason' => 'fake', 'description' => 'Not genuine.', 'evidence' => [UploadedFile::fake()->image('e.jpg')],
        ], ['Accept' => 'application/json'])->json('data.dispute.evidence.0.url');

        $this->get($proofUrl)->assertOk();
        $this->get($evidenceUrl)->assertOk();
        $this->get(strtok($proofUrl, '?'))->assertForbidden();
        $this->get(strtok($evidenceUrl, '?'))->assertForbidden();
    }
}
