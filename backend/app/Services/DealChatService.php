<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\DealAgreement;
use App\Models\DealMessage;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Chat between the buyer and seller of one deal, and agreements during a dispute.
 *   - open once both parties have joined; read-only after the deal ends (COMPLETED / REFUNDED / CANCELLED)
 *   - text (max 2000) and/or one photo per message, 30 messages per minute per user
 *   - the other party gets a push (not saved in the inbox, so chat does not flood it)
 *   - agreements never move money: the admin sees "Both parties agreed" and still decides
 */
class DealChatService
{
    public const PER_MINUTE = 30;

    private const DISK = 'local';

    public function __construct(private Notifier $notifier) {}

    public function canRead(Deal $deal, User $user): bool
    {
        return $deal->buyer_id && $deal->seller_id && in_array($user->id, [$deal->buyer_id, $deal->seller_id], true);
    }

    public function canSend(Deal $deal, User $user): bool
    {
        return $this->canRead($deal, $user) && ! in_array($deal->status, Deal::FINAL_STATUSES, true);
    }

    public function send(Deal $deal, User $user, ?string $body, ?UploadedFile $photo = null): DealMessage
    {
        $this->ensureCanRead($deal, $user);
        if (! $this->canSend($deal, $user)) {
            throw new BusinessRuleException('This deal has ended, so the chat is closed.', 'CHAT_CLOSED');
        }
        $body = $body !== null ? trim($body) : null;
        if (($body === null || $body === '') && $photo === null) {
            throw new BusinessRuleException('Write a message or add a photo.', 'EMPTY_MESSAGE', 422);
        }
        $key = "chat:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            throw new BusinessRuleException('You are sending messages too fast. Wait a moment.', 'TOO_FAST', 429);
        }
        RateLimiter::hit($key, 60);

        $path = $photo?->store("deals/{$deal->code}/chat", self::DISK);
        try {
            $message = $deal->messages()->create(['user_id' => $user->id, 'body' => $body ?: null, 'photo_path' => $path]);
        } catch (\Throwable $e) {
            $path && Storage::disk(self::DISK)->delete($path);
            throw $e;
        }
        $this->markRead($deal, $user);

        $other = $user->id === $deal->buyer_id ? $deal->seller : $deal->buyer;
        $this->notifier->notify($other, "Message from {$user->name}", $body ? Str::limit($body, 90) : 'Sent a photo',
            ['deal_id' => $deal->id, 'screen' => 'chat'], inbox: false);

        return $message;
    }

    public function markRead(Deal $deal, User $user): void
    {
        $last = (int) $deal->messages()->max('id');
        DB::table('deal_chat_reads')->upsert(
            [['deal_id' => $deal->id, 'user_id' => $user->id, 'last_read_id' => $last, 'created_at' => now(), 'updated_at' => now()]],
            ['deal_id', 'user_id'], ['last_read_id', 'updated_at'],
        );
    }

    /** Messages from the other party (and system lines) I have not seen yet. */
    public function unreadCount(Deal $deal, User $user): int
    {
        if (! $this->canRead($deal, $user)) {
            return 0;
        }
        $lastRead = (int) DB::table('deal_chat_reads')->where(['deal_id' => $deal->id, 'user_id' => $user->id])->value('last_read_id');

        return $deal->messages()->where('id', '>', $lastRead)->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id))->count();
    }

    // ---------- Agreements (only while the dispute is open) ----------

    public function propose(Deal $deal, User $user, string $outcome, ?string $note): DealAgreement
    {
        $this->ensureCanRead($deal, $user);
        $this->ensureOpenDispute($deal);
        if (! in_array($outcome, DealAgreement::OUTCOMES, true)) {
            throw new BusinessRuleException('Choose refund, release or refund after return.', 'INVALID_OUTCOME', 422);
        }
        if ($deal->agreements()->where('status', 'pending')->exists()) {
            throw new BusinessRuleException('There is already a proposal waiting for an answer.', 'PROPOSAL_PENDING');
        }

        $agreement = $deal->agreements()->create(['proposed_by' => $user->id, 'outcome' => $outcome, 'note' => $note ? trim($note) : null]);
        $this->systemLine($deal, "{$user->name} proposed: ".DealAgreement::LABELS[$outcome].($note ? " ({$agreement->note})" : '').'.');

        $other = $user->id === $deal->buyer_id ? $deal->seller : $deal->buyer;
        $this->notifier->notify($other, 'New proposal to settle the dispute',
            "{$user->name} proposes: ".DealAgreement::LABELS[$outcome].'. Open the deal to accept or decline.', ['deal_id' => $deal->id, 'screen' => 'chat']);

        return $agreement;
    }

    /** The OTHER party accepts or declines; the proposer can only withdraw. */
    public function answer(DealAgreement $agreement, User $user, string $answer): DealAgreement
    {
        $deal = $agreement->deal;
        $this->ensureCanRead($deal, $user);
        if ($agreement->status !== 'pending') {
            throw new BusinessRuleException('This proposal was already answered.', 'ALREADY_ANSWERED');
        }
        $isProposer = $agreement->proposed_by === $user->id;
        if ($answer === 'withdrawn' ? ! $isProposer : $isProposer) {
            throw new BusinessRuleException($isProposer ? 'The other party has to answer your proposal.' : 'Only the proposer can withdraw it.', 'NOT_ALLOWED', 403);
        }
        $this->ensureOpenDispute($deal);

        $agreement->forceFill(['status' => $answer, 'answered_at' => now()])->save();
        $words = ['accepted' => 'accepted', 'declined' => 'declined', 'withdrawn' => 'withdrew'][$answer];
        $this->systemLine($deal, "{$user->name} {$words} the proposal: ".DealAgreement::LABELS[$agreement->outcome].'.'
            .($answer === 'accepted' ? ' The admin will see that you both agree and makes the final decision.' : ''));

        if ($answer !== 'withdrawn') {
            $this->notifier->notify($agreement->proposer, $answer === 'accepted' ? 'Proposal accepted' : 'Proposal declined',
                "{$user->name} {$words} your proposal for {$deal->title}.", ['deal_id' => $deal->id, 'screen' => 'chat']);
        }

        return $agreement;
    }

    /** The latest accepted agreement of the deal's current dispute round, if any (shown to the admin). */
    public static function acceptedAgreement(Deal $deal): ?DealAgreement
    {
        $since = $deal->dispute?->return_problem_at ?? $deal->dispute?->created_at;

        return $since ? $deal->agreements()->where('status', 'accepted')->where('answered_at', '>=', $since)->latest('id')->first() : null;
    }

    private function systemLine(Deal $deal, string $text): void
    {
        $deal->messages()->create(['user_id' => null, 'body' => $text]);
    }

    private function ensureCanRead(Deal $deal, User $user): void
    {
        if (! $this->canRead($deal, $user)) {
            throw new BusinessRuleException('Only the buyer and the seller of this deal can use its chat.', 'NOT_A_PARTY', 403);
        }
    }

    private function ensureOpenDispute(Deal $deal): void
    {
        if ($deal->status !== Deal::STATUS_DISPUTED || $deal->dispute?->status !== Dispute::STATUS_OPEN) {
            throw new BusinessRuleException('Agreements can only be made while the deal is disputed.', 'NOT_DISPUTED');
        }
    }
}
