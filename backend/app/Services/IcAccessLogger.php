<?php

namespace App\Services;

use App\Models\IcAccessLog;
use App\Models\User;
use App\Models\Verification;

/**
 * Records every time an admin looks at IC data (PDPA: access to personal data must be traceable).
 *
 * The same admin looking at the same thing again within 5 minutes is NOT logged again:
 * a video player sends many small requests while playing, and refreshing a page should not fill the log.
 */
class IcAccessLogger
{
    public const DEDUPE_MINUTES = 5;

    public function record(User $admin, User|int $subject, string $action, ?Verification $verification = null): void
    {
        $subjectId = $subject instanceof User ? $subject->id : $subject;

        $recent = IcAccessLog::where('admin_id', $admin->id)
            ->where('subject_user_id', $subjectId)
            ->where('verification_id', $verification?->id)
            ->where('action', $action)
            ->where('created_at', '>=', now()->subMinutes(self::DEDUPE_MINUTES))
            ->exists();

        if ($recent) {
            return;
        }

        IcAccessLog::create([
            'admin_id' => $admin->id,
            'subject_user_id' => $subjectId,
            'verification_id' => $verification?->id,
            'action' => $action,
            'ip_address' => request()?->ip(),
        ]);
    }
}
