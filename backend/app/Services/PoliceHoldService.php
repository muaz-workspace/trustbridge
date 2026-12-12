<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Dispute;
use App\Models\PoliceReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Police hold (no status change: the deal stays DISPUTED and the money stays held).
 *
 *   holdForPolice         admin cannot tell who lied: both parties make a police report
 *   uploadPoliceDocument  each party uploads their report, later the police result; then the admin decides
 *                         (DisputeService::resolve). Reminders every 14 days: DeadlineService.
 */
class PoliceHoldService
{
    public function __construct(private Notifier $notifier) {}

    /** Admin puts the dispute on police hold. Both parties are told to make a police report. */
    public function holdForPolice(Dispute $dispute, User $admin, string $note): Dispute
    {
        if (! $admin->can('move-money')) {
            throw new BusinessRuleException('Only an admin or finance staff can put a dispute on police hold.', 'NOT_ALLOWED', 403);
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

        $path = $file->store("deals/{$deal->code}/police", 'local');
        try {
            $report = $dispute->policeReports()->create([
                'user_id' => $user->id, 'kind' => $kind, 'report_number' => trim($reportNumber),
                'file_path' => $path, 'note' => $note ? trim($note) : null,
            ]);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        $other = $user->id === $deal->buyer_id ? $deal->seller : $deal->buyer;
        $this->notifier->notify($other, $kind === 'result' ? 'Police result uploaded' : 'Police report uploaded',
            'The other party uploaded their police '.($kind === 'result' ? 'result' : 'report')." for {$deal->title}.", ['deal_id' => $deal->id]);

        return $report;
    }
}
