<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\AccountDeletion;
use App\Models\Deal;
use App\Models\InboxMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Admin "Delete user" (super admin only, gate 'delete-users').
 *
 * Deals are financial records, so we never delete them. That gives three cases:
 *
 *  1. BLOCKED      the user is in a deal that still involves money (paying, funds held, shipped, disputed,
 *                  or completed but the seller is not paid yet). Finish / resolve those deals first.
 *  2. REMOVED      the user never had a deal: the user row is deleted completely
 *                  (verifications, reviews, reports, devices go with it: cascadeOnDelete in the migrations).
 *  3. ANONYMISED   the user has old deals: personal data is wiped (name, email, phone, password, bank, IC
 *                  files and numbers, photo, logins), the row stays as "Deleted user #12" so the old deals,
 *                  receipts and history still make sense. Open deals without money are cancelled first.
 *
 * Both 2 and 3 write an account_deletions row (who deleted, when, why).
 */
class UserDeletionService
{
    /** Deal states where money is involved and the deal is not finished. */
    public const MONEY_STATES = [
        Deal::STATUS_PAYMENT_PENDING,
        Deal::STATUS_FUNDS_HELD,
        Deal::STATUS_SHIPPED,
        Deal::STATUS_DISPUTED,
        Deal::STATUS_RETURN_REQUESTED,
        Deal::STATUS_RETURN_SHIPPED,
    ];

    /** Deal states with no money yet: cancelled automatically when the user is deleted. */
    public const CANCELLABLE_STATES = [Deal::STATUS_PENDING_ACCEPTANCE, Deal::STATUS_AWAITING_PAYMENT];

    public function __construct(private DealStateMachine $stateMachine) {}

    /**
     * Reasons this user cannot be deleted right now (empty = OK). Shown to the admin in the dialog.
     *
     * @return list<string>
     */
    public function blockers(User $user, ?User $admin = null): array
    {
        $reasons = [];

        if ($admin && $user->id === $admin->id) {
            $reasons[] = 'You cannot delete your own account.';
        }
        if ($user->isAdmin()) {
            $reasons[] = 'This is a staff account. Staff accounts cannot be deleted here.';
        }
        if ($user->isDeleted()) {
            $reasons[] = 'This account is already deleted.';
        }

        $moneyDeals = $user->allDeals()->whereIn('status', self::MONEY_STATES)->pluck('code');
        if ($moneyDeals->isNotEmpty()) {
            $reasons[] = 'Deals still holding money: '.$moneyDeals->implode(', ').'. Wait until they are completed or refunded.';
        }

        $unpaid = Deal::where('seller_id', $user->id)->where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at')->pluck('code');
        if ($unpaid->isNotEmpty()) {
            $reasons[] = 'Seller payout not recorded yet for: '.$unpaid->implode(', ').'. Pay the seller first.';
        }

        return $reasons;
    }

    /** What will happen, in words, for the confirmation dialog. */
    public function preview(User $user): string
    {
        $deals = $user->allDeals()->count();
        if ($deals === 0) {
            return 'This user has no deals. The account and all its data will be removed completely.';
        }

        $cancel = $user->allDeals()->whereIn('status', self::CANCELLABLE_STATES)->count();

        return "This user has {$deals} deal(s), which must be kept as financial records. "
            .'Their personal data (name, email, phone, password, bank details, IC data and files, photo, logins) '
            .'will be wiped and the account shown as "Deleted user #'.$user->id.'".'
            .($cancel > 0 ? " {$cancel} open deal(s) without payment will be cancelled." : '');
    }

    /** @return string 'removed' or 'anonymised' */
    public function delete(User $user, User $admin, string $reason): string
    {
        if (! $admin->can('delete-users')) {
            throw new BusinessRuleException('Only a super admin can delete users.', 'NOT_ALLOWED', 403);
        }
        if (trim($reason) === '') {
            throw new BusinessRuleException('A reason is required.', 'REASON_REQUIRED', 422);
        }

        $filesToDelete = [];

        $method = DB::transaction(function () use ($user, $admin, $reason, &$filesToDelete) {
            // Lock the user so they cannot start a new deal or payment while we delete them.
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($blockers = $this->blockers($user, $admin)) {
                throw new BusinessRuleException(implode(' ', $blockers), 'CANNOT_DELETE_USER');
            }

            // Open deals without money: cancel through the state machine (history row + push to the other party).
            $cancelled = 0;
            foreach ($user->allDeals()->whereIn('status', self::CANCELLABLE_STATES)->get() as $deal) {
                $this->stateMachine->transition($deal, Deal::STATUS_CANCELLED, $admin, 'Cancelled: the other party\'s account was deleted by an admin.');
                $cancelled++;
            }

            // Personal files: IC photos, face videos, profile photo
            foreach ($user->verifications as $v) {
                array_push($filesToDelete, $v->ic_front_path, $v->ic_back_path, $v->face_video_path);
            }
            $filesToDelete[] = $user->avatar_path;

            $dealsKept = $user->allDeals()->count();
            $method = $dealsKept === 0 ? 'removed' : 'anonymised';

            AccountDeletion::create([
                'former_user_id' => $user->id,
                'method' => $method,
                'reason' => $reason,
                'deals_kept' => $dealsKept,
                'deals_cancelled' => $cancelled,
                'admin_id' => $admin->id,
            ]);

            if ($method === 'removed') {
                $user->tokens()->delete();
                $user->delete(); // verifications, devices, reviews, reports, moderation history: cascadeOnDelete

                return $method;
            }

            // Anonymise: keep the row (old deals point to it), wipe everything personal.
            $user->verifications()->delete();
            $user->tokens()->delete();        // logged out everywhere
            $user->deviceTokens()->delete();  // no more push notifications
            $user->inboxMessages()->delete(); // old messages can mention deals and names

            // Other people's inbox rows about the shared deals may contain this user's name: replace it.
            $oldName = $user->name;
            $newName = "Deleted user #{$user->id}";
            $dealIds = $user->allDeals()->pluck('id');
            if ($oldName !== '') {
                foreach (InboxMessage::whereIn('deal_id', $dealIds)->get() as $message) {
                    $message->title = str_replace($oldName, $newName, $message->title);
                    $message->body = str_replace($oldName, $newName, $message->body);
                    $message->save();
                }
            }

            $user->forceFill([
                'name' => "Deleted user #{$user->id}",
                'email' => "deleted-{$user->id}@deleted.trustbridge.invalid", // frees the email; login impossible
                'phone' => null,
                'password' => Hash::make(Str::random(64)),
                'google_id' => null,                       // "Sign in with Google" no longer finds this account
                'remember_token' => null,
                'avatar_path' => null,
                'location_area' => null,
                'location_updated_at' => null,
                'payout_bank_name' => null,
                'payout_account_holder' => null,
                'payout_account_number' => null,
                'verification_status' => User::VERIFICATION_UNVERIFIED,
                'account_status' => User::ACCOUNT_SUSPENDED, // even if someone got in, they could not trade
                'account_deleted_at' => now(),
            ])->save();

            return $method;
        });

        // Delete files only after the database change is committed (if it failed, the files are still needed).
        Storage::disk('local')->delete(array_values(array_filter($filesToDelete)));

        return $method;
    }
}
