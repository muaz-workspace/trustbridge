<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Models\UserReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Users report other users; an admin resolves the report (no action / flag / suspend).
 * Flag and suspend go through ModerationService, so they appear in the moderation history.
 */
class ReportService
{
    public function __construct(private ModerationService $moderation, private Notifier $notifier) {}

    /** @param UploadedFile[] $photos up to 3 */
    public function create(User $reporter, User $reported, string $reason, string $description, ?int $dealId, array $photos): UserReport
    {
        if ($reporter->id === $reported->id || $reported->isAdmin()) {
            throw new BusinessRuleException('You cannot report this account.', 'CANNOT_REPORT', 403);
        }
        if (! $reported->profileVisibleTo($reporter)) {
            throw new BusinessRuleException('You can only report someone you have a deal with.', 'PROFILE_NOT_VISIBLE', 403);
        }
        if ($dealId !== null && ! $reported->dealsAsSeller()->whereKey($dealId)->exists() && ! $reported->dealsAsBuyer()->whereKey($dealId)->exists()) {
            throw new BusinessRuleException('That deal does not involve this user.', 'DEAL_MISMATCH', 422);
        }
        $alreadyOpen = UserReport::where('reporter_id', $reporter->id)->where('reported_user_id', $reported->id)
            ->where('status', UserReport::STATUS_OPEN)->exists();
        if ($alreadyOpen) {
            throw new BusinessRuleException('You already reported this user. An admin is reviewing it.', 'ALREADY_REPORTED');
        }

        $paths = array_map(fn (UploadedFile $p) => $p->store("reports/{$reported->id}", 'local'), $photos);
        try {
            return DB::transaction(function () use ($reporter, $reported, $reason, $description, $dealId, $paths) {
                $report = UserReport::create([
                    'reporter_id' => $reporter->id, 'reported_user_id' => $reported->id,
                    'deal_id' => $dealId, 'reason' => $reason, 'description' => $description,
                ]);
                foreach ($paths as $path) {
                    $report->photos()->create(['path' => $path]);
                }

                return $report;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }
    }

    /** @param 'no_action'|'flagged'|'suspended' $outcome */
    public function resolve(UserReport $report, User $admin, string $outcome, string $note): UserReport
    {
        if (! $admin->can('resolve-reports')) {
            throw new BusinessRuleException('Only a reviewer or super admin can resolve reports.', 'NOT_ALLOWED', 403);
        }

        $report = DB::transaction(function () use ($report, $admin, $outcome, $note) {
            $locked = UserReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== UserReport::STATUS_OPEN) {
                throw new BusinessRuleException('This report is already resolved.', 'REPORT_RESOLVED');
            }

            $action = ['flagged' => 'flag', 'suspended' => 'suspend'][$outcome] ?? null;
            if ($action) {
                $this->moderation->apply($locked->reportedUser, $admin, $action, "User report #{$locked->id}: {$note}");
            }

            $locked->forceFill([
                'status' => UserReport::STATUS_RESOLVED, 'outcome' => $outcome, 'admin_note' => $note,
                'resolved_by' => $admin->id, 'resolved_at' => now(),
            ])->save();

            return $locked;
        });

        // Tell the reporter it was looked at (not what happened to the other person).
        $this->notifier->notify($report->reporter, 'Your report was reviewed',
            "Thank you. An admin reviewed your report about {$report->reportedUser->name}.", ['screen' => 'home', 'deal_id' => $report->deal_id]);

        return $report;
    }
}
