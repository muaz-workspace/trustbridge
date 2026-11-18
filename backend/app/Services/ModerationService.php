<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Dispute;
use App\Models\ModerationAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Admin moderation (DESIGN.md section 6, "User moderation").
 *
 *   flag       active    -> flagged     can still trade; others see a "Flagged by admin" warning
 *   unflag     flagged   -> active
 *   suspend    active / flagged -> suspended   can log in and view deals, but not create/join/pay
 *   unsuspend  suspended -> active
 *
 * Every action needs a reason and writes a moderation_actions row (the user's history).
 * It can be linked to the dispute that caused it.
 */
class ModerationService
{
    /** action => [allowed current statuses, new status] */
    public const RULES = [
        'flag' => [[User::ACCOUNT_ACTIVE], User::ACCOUNT_FLAGGED],
        'unflag' => [[User::ACCOUNT_FLAGGED], User::ACCOUNT_ACTIVE],
        'suspend' => [[User::ACCOUNT_ACTIVE, User::ACCOUNT_FLAGGED], User::ACCOUNT_SUSPENDED],
        'unsuspend' => [[User::ACCOUNT_SUSPENDED], User::ACCOUNT_ACTIVE],
    ];

    /** Is this action possible for the user's current account status? (used to show/hide buttons) */
    public function canApply(User $user, string $action): bool
    {
        return isset(self::RULES[$action])
            && ! $user->isAdmin()
            && ! $user->isDeleted()
            && in_array($user->account_status, self::RULES[$action][0], true);
    }

    public function apply(User $user, User $admin, string $action, string $reason, ?Dispute $dispute = null): ModerationAction
    {
        if (! $admin->can('moderate-users')) {
            throw new BusinessRuleException('Only a reviewer or super admin can flag or suspend users.', 'NOT_ALLOWED', 403);
        }

        if ($user->isAdmin()) {
            throw new BusinessRuleException('Admin accounts cannot be moderated here.', 'CANNOT_MODERATE_ADMIN', 403);
        }

        if (! isset(self::RULES[$action])) {
            throw new BusinessRuleException("Unknown action {$action}.", 'INVALID_ACTION', 422);
        }

        if (trim($reason) === '') {
            throw new BusinessRuleException('A reason is required.', 'REASON_REQUIRED', 422);
        }

        return DB::transaction(function () use ($user, $admin, $action, $reason, $dispute) {
            // Lock the user row so two admins cannot change the status at the same time.
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            [$allowedFrom, $newStatus] = self::RULES[$action];

            if (! in_array($locked->account_status, $allowedFrom, true)) {
                throw new BusinessRuleException(
                    "Cannot {$action} {$locked->name}: account is {$locked->account_status}.",
                    'INVALID_MODERATION',
                );
            }

            $locked->account_status = $newStatus;
            $locked->save();

            return ModerationAction::create([
                'user_id' => $locked->id,
                'admin_id' => $admin->id,
                'action' => $action,
                'reason' => $reason,
                'dispute_id' => $dispute?->id,
            ]);
        });
    }
}
