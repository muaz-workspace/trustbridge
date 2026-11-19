<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Deal;
use App\Models\DetailRequest;
use App\Models\User;
use App\Models\Verification;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Requests for the OTHER party's details, released by an admin in stages (PDPA: purpose, minimum data, logged, time-limited):
 *   stage 1  full name (as on the verified IC) + phone          gate release-contact-details (super, reviewer)
 *   stage 2  IC number + IC front photo, only after stage 1     gate disclose-to-authorities (super only)
 *            and only with a police report number + file
 * The requester must be a party of a deal that was paid. The other party is told when their details are shared;
 * stage 2 is also written to ic_access_logs ("disclosed_to_user"). Bank details are never released to users.
 */
class DetailRequestService
{
    private const DISK = 'local';

    public function __construct(private Notifier $notifier, private IcAccessLogger $icLog) {}

    public function request(Deal $deal, User $requester, int $stage, string $reason, ?string $policeNumber = null, ?UploadedFile $policeReport = null): DetailRequest
    {
        if (! in_array($requester->id, [$deal->buyer_id, $deal->seller_id], true) || ! $deal->buyer_id || ! $deal->seller_id) {
            throw new BusinessRuleException('Only the buyer or seller of this deal can ask for the other party\'s details.', 'NOT_A_PARTY', 403);
        }
        if ($deal->paid_at === null) {
            throw new BusinessRuleException('Details can only be requested for a deal that was paid.', 'NOT_PAID');
        }
        if (! in_array($stage, [1, 2], true) || trim($reason) === '') {
            throw new BusinessRuleException('Choose the stage and explain why you need the details.', 'INVALID_REQUEST', 422);
        }
        $subjectId = $requester->id === $deal->buyer_id ? $deal->seller_id : $deal->buyer_id;
        $mine = DetailRequest::where(['deal_id' => $deal->id, 'requester_id' => $requester->id]);
        if ((clone $mine)->where('status', DetailRequest::STATUS_PENDING)->exists()) {
            throw new BusinessRuleException('You already have a request waiting for the admin.', 'REQUEST_PENDING');
        }
        if ($stage === 2) {
            if (! (clone $mine)->where(['stage' => 1, 'status' => DetailRequest::STATUS_APPROVED])->exists()) {
                throw new BusinessRuleException('Stage 2 is only possible after the admin released stage 1 (name and phone).', 'STAGE_1_FIRST');
            }
            if (! $policeNumber || ! $policeReport) {
                throw new BusinessRuleException('Stage 2 needs your police report number and a photo or PDF of the report.', 'POLICE_REPORT_NEEDED', 422);
            }
        }

        $path = $policeReport?->store("deals/{$deal->code}/detail-requests", self::DISK);
        try {
            return DetailRequest::create([
                'deal_id' => $deal->id, 'requester_id' => $requester->id, 'subject_id' => $subjectId, 'stage' => $stage,
                'reason' => trim($reason), 'police_report_number' => $policeNumber ? trim($policeNumber) : null, 'police_report_path' => $path,
            ]);
        } catch (\Throwable $e) {
            $path && Storage::disk(self::DISK)->delete($path);
            throw $e;
        }
    }

    public function approve(DetailRequest $request, User $admin, string $note): DetailRequest
    {
        $this->ensureCanDecide($request, $admin);
        $request->forceFill([
            'status' => DetailRequest::STATUS_APPROVED, 'admin_note' => trim($note), 'decided_by' => $admin->id,
            'decided_at' => now(), 'expires_at' => now()->addDays(DetailRequest::SHOW_DAYS),
        ])->save();

        $deal = $request->deal;
        $what = $request->stage === 2 ? 'your name, phone, IC number and IC photo' : 'your name and phone number';
        $this->notifier->notify($request->subject, 'Your details were shared',
            "TrustBridge shared {$what} with the other party of {$deal->title}. Reason: {$request->reason}", ['deal_id' => $deal->id]);
        $this->notifier->notify($request->requester, 'Details request approved',
            "The admin released the other party's details for {$deal->title}. Open the deal to see them.", ['deal_id' => $deal->id]);
        if ($request->stage === 2) {
            $this->icLog->record($admin, $request->subject_id, 'disclosed_to_user', self::approvedVerification($request->subject));
        }

        return $request;
    }

    public function reject(DetailRequest $request, User $admin, string $note): DetailRequest
    {
        $this->ensureCanDecide($request, $admin);
        $request->forceFill(['status' => DetailRequest::STATUS_REJECTED, 'admin_note' => trim($note), 'decided_by' => $admin->id, 'decided_at' => now()])->save();
        $this->notifier->notify($request->requester, 'Details request rejected', "Reason: {$request->admin_note}", ['deal_id' => $request->deal_id]);

        return $request;
    }

    /** What the requester may see now (null if nothing is released). Names come from the approved IC, not the account name. */
    public static function released(DetailRequest $request): ?array
    {
        if (! $request->isReleased()) {
            return null;
        }
        $subject = $request->subject;
        $verification = self::approvedVerification($subject);
        $details = [
            'full_name' => $verification?->full_name ?? $subject->name,
            'phone' => $subject->phone,
            'phone_display' => Phone::pretty($subject->phone),
        ];
        if ($request->stage === 2 && $verification) {
            $details['ic_number'] = $verification->ic_number;
            $details['ic_photo_url'] = \Illuminate\Support\Facades\URL::temporarySignedRoute('files.detail-ic', now()->addMinutes(30), ['detailRequest' => $request->id]);
        }

        return $details;
    }

    public static function approvedVerification(User $user): ?Verification
    {
        return $user->verifications()->where('status', Verification::STATUS_APPROVED)->latest('id')->first();
    }

    private function ensureCanDecide(DetailRequest $request, User $admin): void
    {
        $gate = $request->stage === 2 ? 'disclose-to-authorities' : 'release-contact-details';
        if (! $admin->can($gate)) {
            throw new BusinessRuleException($request->stage === 2 ? 'Only a super admin can release IC details.' : 'Only a super admin or reviewer can release contact details.', 'NOT_ALLOWED', 403);
        }
        if ($request->status !== DetailRequest::STATUS_PENDING) {
            throw new BusinessRuleException('This request was already decided.', 'ALREADY_DECIDED');
        }
    }
}
