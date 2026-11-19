<?php

namespace Tests\Feature;

use App\Filament\Resources\Deals\Pages\ViewDeal;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** Chat between the buyer and seller of a deal (DealChatService). */
class DealChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function send(User $user, Deal $deal, array $fields)
    {
        Sanctum::actingAs($user);

        return $this->post("/api/deals/{$deal->id}/messages", $fields, ['Accept' => 'application/json']);
    }

    public function test_buyer_and_seller_chat_and_the_other_gets_a_push_but_no_inbox_row(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create();

        $this->send($deal->buyer, $deal, ['body' => 'Is the lens scratched?'])->assertCreated()->assertJsonPath('data.from', 'me');
        $this->send($deal->seller, $deal, ['body' => 'No, see the photo.', 'photo' => UploadedFile::fake()->image('lens.jpg')])->assertCreated();

        Sanctum::actingAs($deal->buyer);
        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.chat_unread', 1)->assertJsonPath('data.chat_open', true);
        $res = $this->getJson("/api/deals/{$deal->id}/messages")->assertOk()->assertJsonPath('can_send', true);
        $this->assertSame(['me', 'other'], array_column($res->json('data'), 'from'));
        $this->get($res->json('data.1.photo_url'))->assertOk(); // signed link to the photo

        $this->postJson("/api/deals/{$deal->id}/messages/read")->assertOk();
        $this->getJson("/api/deals/{$deal->id}")->assertJsonPath('data.chat_unread', 0);
        $this->assertSame(0, $deal->seller->inboxMessages()->count()); // chat is push only
    }

    public function test_only_parties_and_only_after_both_joined(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_FUNDS_HELD)->create();
        $this->send(User::factory()->verified()->create(), $deal, ['body' => 'Hi'])->assertForbidden();

        $open = Deal::factory()->create(); // nobody joined yet
        $this->send($open->seller, $open, ['body' => 'Hi'])->assertForbidden();
    }

    public function test_chat_is_read_only_after_the_deal_ends(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_COMPLETED)->create();
        $this->send($deal->buyer, $deal, ['body' => 'Thanks!'])->assertStatus(409)->assertJsonPath('error_code', 'CHAT_CLOSED');

        Sanctum::actingAs($deal->buyer);
        $this->getJson("/api/deals/{$deal->id}/messages")->assertOk()->assertJsonPath('can_send', false);
    }

    public function test_empty_messages_and_flooding_are_refused(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create();
        $this->send($deal->buyer, $deal, ['body' => '   '])->assertStatus(422);

        for ($i = 0; $i < 30; $i++) {
            $this->send($deal->buyer, $deal, ['body' => "msg {$i}"])->assertCreated();
        }
        $this->send($deal->buyer, $deal, ['body' => 'one too many'])->assertStatus(429);
    }

    public function test_admin_reads_the_chat_on_the_deal_page(): void
    {
        $deal = Deal::factory()->withBuyer(Deal::STATUS_SHIPPED)->create();
        $this->send($deal->buyer, $deal, ['body' => 'Where is my parcel?'])->assertCreated();

        $this->actingAs(User::factory()->admin()->create());
        Livewire::test(ViewDeal::class, ['record' => $deal->id])->assertSee('Where is my parcel?');
    }
}
