<?php

namespace App\Services;

use App\Events\DisputeResponded;
use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\Dispute;
use App\Models\EvidenceRequest;
use App\Models\PoliceReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Dispute flow (DESIGN.md section 6). A dispute freezes the money until an admin decides.
 *
 *   raise    buyer, SHIPPED and within inspection_days     SHIPPED -> DISPUTED
 *   respond  seller adds their side + photos (once)        (no status change)
 *   resolve  admin: full refund, full release, or refund after return, with reason
 *            refund              -> DISPUTED -> REFUNDED          (Stripe refund to buyer)
 *            release             -> DISPUTED -> COMPLETED         (seller payout pending)
 *            refund_after_return -> DISPUTED -> RETURN_REQUESTED  (money stays held; the buyer sends the item back)
 *
 * Refund after return (so a buyer who lies cannot keep both the item and the money):
 *   shipReturn          buyer sends the item back, within return_days      RETURN_REQUESTED -> RETURN_SHIPPED
 *   confirmReturn       seller: "item received back"                      RETURN_SHIPPED   -> REFUNDED
 *   reportReturnProblem seller: wrong / different / missing item          RETURN_SHIPPED   -> DISPUTED (admin decides again)
 *   (deals:process-deadlines: not sent back in time -> COMPLETED; seller did not check in time -> REFUNDED)
 *
 * Police hold (no status change; the deal stays DISPUTED and the money held):
 *   holdForPolice         admin cannot tell who lied: both parties make a police report
 *   uploadPoliceDocument  each party uploads their report, later the police result; then the admin decides
 *
 * Ask for more evidence (before deciding, no status change):
 *   askForEvidence  admin asks the buyer and/or seller a question
 *   answerRequest   that party answers with text + up to 5 photos (once per question)
 */
class DisputeService
{
    private const DISK = 'local';

    public function __construct(
        private DealStateMachine $stateMachine,
        private PaymentService $payments,
        private ModerationService $moderation,
        private Notifier $notifier,
    ) {}

    /**
     * Admin asks one or both parties a question before deciding. Each party gets a notification.
     *
     * @param  array<'buyer'|'seller'>  $parties
     * @return EvidenceRequest[]
     */
    public function askForEvidence(Dispute $dispute, User $admin, array $parties, string $question): array
    {
        if (! $admin->can('move-money')) { // the people who decide disputes
            throw new BusinessRuleException('Only a finance or super admin can ask for evidence.', 'NOT_ALLOWED', 403);
        }
        if ($dispute->status !== Dispute::STATUS_OPEN) {
            throw new BusinessRuleException('This dispute is already resolved.', 'DISPUTE_RESOLVED');
        }
        $parties = array_values(array_unique(array_intersect($parties, EvidenceRequest::PARTIES)));
        if ($parties === [] || trim($question) === '') {
            throw new BusinessRuleException('Choose who to ask and write the question.', 'INVALID_REQUEST', 422);
        }

        $requests = DB::transaction(fn () => array_map(fn (string $party) => $dispute->evidenceRequests()->create([
            'party' => $party, 'question' => trim($question), 'requested_by' => $admin->id,
        ]), $parties));

        $deal = $dispute->deal;
        foreach ($requests as $request) {
            $this->notifier->notify($request->party === 'buyer' ? $deal->buyer : $deal->seller,
                'The admin needs more evidence', "About {$deal->title}: {$request->question}", ['deal_id' => $deal->id]);
        }

        return $requests;
    }

    /** Admin puts the dispute on police hold. Both parties are told to make a police report. */
    public function holdForPolice(Dispute $dispute, User $admin, string $note): Dispute
    {
        if (! $admin->can('move-money')) {
            throw new BusinessRuleException('Only a finance or super admin can put a dispute on police hold.', 'NOT_ALLOWED', 403);
        }
        if ($dispute->status !== Dispute::STATUS_OPEN) {
            throw new BusinessRuleException('This dispute is already resolved.', 'DISPUTE_RESOLVED');
        }
        if ($dispute->police_hold_at !== null) {
            throw new BusinessRuleException('This dispute is already on police hold.', 'ALREADY_ON_HOLD');
        }

        $dispute->forceFill(['police_hold_at' => now(), 'police_hold_note' => trim($note), 'police_reminder_sent_at' => now()])->save();

        $deal = $dispute->deal;
        foreach ([$deal->buyer, $deal->seller] as $party) {
            $this->notifier->notify($party, 'Police report needed',
                "The admin cannot decide {$deal->title} yet and keeps the money held. Make a police report and upload it in the deal. ".trim($note),
                ['deal_id' => $deal->id]);
        }

        return $dispute;
    }

    /**
     * A party uploads their police report, or later the police result (only after their own report).
     *
     * @param  'report'|'result'  $kind
     */
    public function uploadPoliceDocument(Dispute $dispute, User $user, string $kind, string $reportNumber, UploadedFile $file, ?string $note = null): PoliceReport
    {
        $deal = $dispute->deal;
        if (! in_array($user->id, [$deal->buyer_id, $deal->seller_id], true)) {
            throw new BusinessRuleException('Only the buyer or seller can upload a police report.', 'NOT_A_PARTY', 403);
        }
        if (! $dispute->isOnPoliceHold()) {
            throw new BusinessRuleException('The admin has not asked for a police report.', 'NOT_ON_POLICE_HOLD');
        }
        $mine = $dispute->policeReports()->where('user_id', $user->id);
        if ($kind === PoliceReport::KIND_RESULT && ! (clone $mine)->where('kind', PoliceReport::KIND_REPORT)->exists()) {
            throw new BusinessRuleException('Upload your police report first.', 'REPORT_FIRST');
        }
        if ((clone $mine)->where('kind', PoliceReport::KIND_RESULT)->exists()) {
            throw new BusinessRuleException('You have already uploaded the police result.', 'ALREADY_UPLOADED');
        }

        $path = $file->store("deals/{$deal->code}/police", self::DISK);
        try {
            $report = $dispute->policeReports()->create([
                'user_id' => $user->id, 'kind' => $kind, 'report_number' => trim($reportNumber),
                'file_path' => $path, 'note' => $note ? trim($note) : null,
            ]);
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }

        $other = $user->id === $deal->buyer_id ? $deal->seller : $deal->buyer;
        $this->notifier->notify($other, $kind === 'result' ? 'Police result uploaded' : 'Police report uploaded',
            'The other party uploaded their police '.($kind === 'result' ? 'result' : 'report')." for {$deal->title}.", ['deal_id' => $deal->id]);

        return $report;
    }

    /** The asked party answers an admin question (text + up to 5 photos, stored as dispute evidence). */
    public function answerRequest(EvidenceRequest $request, User $user, string $answer, array $photos = []): EvidenceRequest
    {
        $dispute = $request->dispute;
        $deal = $dispute->deal;
        $askedId = $request->party === 'buyer' ? $deal->buyer_id : $deal->seller_id;

        if ($user->id !== $askedId) {
            throw new BusinessRuleException('This question was not asked to you.', 'NOT_ASKED', 403);
        }
        if ($dispute->status !== Dispute::STATUS_OPEN) {
            throw new BusinessRuleException('This dispute is already resolved.', 'DISPUTE_RESOLVED');
        }

        $paths = $this->storePhotos($deal, $photos);

        try {
            return DB::transaction(function () use ($request, $user, $answer, $paths, $dispute) {
                $locked = EvidenceRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
                if (! $locked->isOpen()) {
                    throw new BusinessRuleException('You have already answered this question.', 'ALREADY_ANSWERED');
                }
                $locked->forceFill(['answer' => $answer, 'answered_at' => now()])->save();
                foreach ($paths as $path) {
                    $dispute->evidence()->create(['user_id' => $user->id, 'path' => $path]);
                }

                return $locked;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($paths);
            throw $e;
        }
    }

    /**
     * @param  UploadedFile[]  $photos  up to 5
     */
    public function raise(Deal $deal, User $buyer, string $reason, string $description, array $photos = []): Dispute
    {
        if ($deal->buyer_id !== $buyer->id) {
            throw new BusinessRuleException('Only the buyer can raise a dispute.', 'NOT_THE_BUYER', 403);
        }

        if ($deal->status !== Deal::STATUS_SHIPPED) {
            throw new BusinessRuleException('A dispute can only be raised after the item is shipped.', 'NOT_SHIPPED');
        }

        if (! $deal->isWithinInspectionPeriod()) {
            throw new BusinessRuleException(
                "The {$deal->inspection_days}-day inspection period is over.",
                'INSPECTION_PERIOD_OVER',
            );
        }

        DealService::ensureUnboxingVideo($deal); // the unboxing video is the main evidence for the admin

        $paths = $this->storePhotos($deal, $photos);

        try {
            $dispute = null;

            $this->stateMachine->transition(
                $deal,
                Deal::STATUS_DISPUTED,
                $buyer,
                'Dispute raised: '.str_replace('_', ' ', $reason),
                function (Deal $locked) use ($buyer, $reason, $description, $paths, &$dispute) {
                    $dispute = $locked->dispute()->create([
                        'raised_by' => $buyer->id,
                        'reason' => $reason,
                        'description' => $description,
                        'status' => Dispute::STATUS_OPEN,
                    ]);

                    foreach ($paths as $path) {
                        $dispute->evidence()->create(['user_id' => $buyer->id, 'path' => $path]);
                    }
                },
            );

            return $dispute;
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($paths);
            throw $e;
        }
    }

    /**
     * @param  UploadedFile[]  $photos  up to 5
     */
    public function respond(Dispute $dispute, User $seller, string $response, array $photos = []): Dispute
    {
        $deal = $dispute->deal;

        if ($deal->seller_id !== $seller->id) {
            throw new BusinessRuleException('Only the seller can respond to this dispute.', 'NOT_THE_SELLER', 403);
        }

        $paths = $this->storePhotos($deal, $photos);

        try {
            return DB::transaction(function () use ($dispute, $seller, $response, $paths) {
                $locked = Dispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();

                if ($locked->status !== Dispute::STATUS_OPEN) {
                    throw new BusinessRuleException('This dispute is already resolved.', 'DISPUTE_RESOLVED');
                }

                if ($locked->seller_response !== null) {
                    throw new BusinessRuleException('You have already responded to this dispute.', 'ALREADY_RESPONDED');
                }

                $locked->seller_response = $response;
                $locked->save();

                foreach ($paths as $path) {
                    $locked->evidence()->create(['user_id' => $seller->id, 'path' => $path]);
                }

                DisputeResponded::dispatch($locked);

                return $locked;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($paths);
            throw $e;
        }
    }

    /**
     * Admin decision. Everything happens in ONE transaction: if the Stripe refund fails,
     * the dispute stays open, the deal stays DISPUTED and no flag/suspend is saved.
     *
     * @param  'refund'|'release'|'refund_after_return'  $decision
     * @param  ?array{target: 'buyer'|'seller', action: 'flag'|'suspend'}  $moderation
     *                                                                                  optional: also flag or suspend the party who tried to cheat (same reason is logged)
     */
    public function resolve(Dispute $dispute, User $admin, string $decision, string $reason, ?array $moderation = null): Dispute
    {
        if (! $admin->can('move-money')) { // refund / release moves money: super + finance only
            throw new BusinessRuleException('Only a finance or super admin can resolve disputes.', 'NOT_ALLOWED', 403);
        }

        if (! in_array($decision, [Dispute::DECISION_REFUND, Dispute::DECISION_RELEASE, Dispute::DECISION_REFUND_AFTER_RETURN], true)) {
            throw new BusinessRuleException('Decision must be refund, release or refund after return.', 'INVALID_DECISION', 422);
        }

        return DB::transaction(function () use ($dispute, $admin, $decision, $reason, $moderation) {
            // Lock the dispute so two admins cannot decide it at the same time.
            $locked = Dispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Dispute::STATUS_OPEN) {
                throw new BusinessRuleException('This dispute is already resolved.', 'DISPUTE_RESOLVED');
            }
            // Second round (the seller reported a problem with the returned item): refund or release only.
            if ($decision === Dispute::DECISION_REFUND_AFTER_RETURN && $locked->return_shipped_at !== null) {
                throw new BusinessRuleException('The item was already sent back once. Decide refund or release.', 'RETURN_ALREADY_DONE', 422);
            }

            $note = "Admin decision ({$decision}): {$reason}";

            if ($moderation) {
                $target = $moderation['target'] === 'buyer' ? $locked->deal->buyer : $locked->deal->seller;
                $this->moderation->apply($target, $admin, $moderation['action'], "Dispute on deal {$locked->deal->code}: {$reason}", $locked);
            }

            if ($decision === Dispute::DECISION_REFUND) {
                $this->payments->refundBuyer($locked->deal, $admin, $note);
            } elseif ($decision === Dispute::DECISION_REFUND_AFTER_RETURN) {
                $this->stateMachine->transition($locked->deal, Deal::STATUS_RETURN_REQUESTED, $admin, $note);
            } else {
                $this->payments->releaseToSeller($locked->deal, $admin, $note);
            }

            $locked->status = Dispute::STATUS_RESOLVED;
            $locked->decision = $decision;
            $locked->decision_reason = $reason;
            $locked->decided_by = $admin->id;
            $locked->decided_at = now();
            $locked->save();

            return $locked;
        });
    }

    /**
     * Buyer sends the item back (refund after return). RETURN_REQUESTED -> RETURN_SHIPPED
     * The seller then has return_check_days to check it.
     */
    public function shipReturn(Deal $deal, User $buyer, string $courier, string $trackingNumber, UploadedFile $proofPhoto): Deal
    {
        if ($deal->buyer_id !== $buyer->id) {
            throw new BusinessRuleException('Only the buyer can send the item back.', 'NOT_THE_BUYER', 403);
        }
        if ($deal->status !== Deal::STATUS_RETURN_REQUESTED) {
            throw new BusinessRuleException('This deal is not waiting for the item to be sent back.', 'NOT_RETURN_REQUESTED');
        }
        if ($deal->returnDueAt()?->isPast()) {
            throw new BusinessRuleException('The time to send the item back has ended.', 'RETURN_PERIOD_OVER');
        }

        $path = $proofPhoto->store("deals/{$deal->code}/return", self::DISK);

        try {
            return $this->stateMachine->transition(
                $deal,
                Deal::STATUS_RETURN_SHIPPED,
                $buyer,
                "Item sent back with {$courier}, tracking {$trackingNumber}",
                fn (Deal $locked) => $locked->dispute->forceFill([
                    'return_courier' => $courier,
                    'return_tracking_number' => $trackingNumber,
                    'return_proof_photo_path' => $path,
                    'return_shipped_at' => now(),
                ])->save(),
            );
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }
    }

    /** Seller: the item came back as it was sent. RETURN_SHIPPED -> REFUNDED (Stripe refund to the buyer). */
    public function confirmReturn(Deal $deal, User $seller): Deal
    {
        $this->ensureSellerChecking($deal, $seller);

        return $this->payments->refundBuyer($deal, $seller, 'Seller confirmed the item came back');
    }

    /**
     * Seller: the returned item is not right (a different item, wrong serial number, damaged, nothing arrived).
     * RETURN_SHIPPED -> DISPUTED: the dispute opens again and the admin decides refund or release.
     *
     * @param  UploadedFile[]  $photos  up to 5
     */
    public function reportReturnProblem(Deal $deal, User $seller, string $problem, array $photos = []): Deal
    {
        $this->ensureSellerChecking($deal, $seller);

        $paths = $this->storePhotos($deal, $photos);

        try {
            return $this->stateMachine->transition(
                $deal,
                Deal::STATUS_DISPUTED,
                $seller,
                'Problem with the returned item: '.Str::limit($problem, 120),
                function (Deal $locked) use ($seller, $problem, $paths) {
                    $dispute = $locked->dispute;
                    $dispute->forceFill([
                        'status' => Dispute::STATUS_OPEN, // back in the admin's queue
                        'decision' => null,
                        'return_problem' => $problem,
                        'return_problem_at' => now(),
                    ])->save();
                    foreach ($paths as $path) {
                        $dispute->evidence()->create(['user_id' => $seller->id, 'path' => $path]);
                    }
                },
            );
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($paths);
            throw $e;
        }
    }

    private function ensureSellerChecking(Deal $deal, User $seller): void
    {
        if ($deal->seller_id !== $seller->id) {
            throw new BusinessRuleException('Only the seller can check the returned item.', 'NOT_THE_SELLER', 403);
        }
        if ($deal->status !== Deal::STATUS_RETURN_SHIPPED) {
            throw new BusinessRuleException('The item has not been sent back yet.', 'NOT_RETURN_SHIPPED');
        }
        if ($deal->returnCheckEndsAt()?->isPast()) {
            throw new BusinessRuleException('The time to check the returned item has ended.', 'RETURN_CHECK_OVER');
        }
    }

    /** @param UploadedFile[] $photos */
    private function storePhotos(Deal $deal, array $photos): array
    {
        return array_map(
            fn (UploadedFile $photo) => $photo->store("deals/{$deal->code}/dispute", self::DISK),
            $photos,
        );
    }
}
