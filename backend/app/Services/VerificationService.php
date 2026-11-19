<?php

namespace App\Services;

use App\Events\VerificationReviewed;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Models\Verification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * All identity verification rules in one place:
 *  - user submits IC front, IC back, face video  -> verification "pending", user "pending"
 *  - admin approves                              -> verification "approved", user "verified"
 *  - admin rejects with reason                   -> verification "rejected", user "rejected"
 *
 * Used by the API controller (submit) and by the Filament admin page (approve / reject).
 */
class VerificationService
{
    /** Files are saved on the private "local" disk: storage/app/private/verifications/{user_id}/ */
    private const DISK = 'local';

    /**
     * @param  array{full_name: string, ic_number: string, liveness_challenge: string}  $data
     */
    public function submit(User $user, array $data, UploadedFile $icFront, UploadedFile $icBack, UploadedFile $faceVideo): Verification
    {
        // Quick checks before we save any file.
        $this->ensureCanSubmit($user);

        // store() gives each file a random name, so nobody can guess the path.
        $folder = "verifications/{$user->id}";
        $paths = [
            'ic_front_path' => $icFront->store($folder, self::DISK),
            'ic_back_path' => $icBack->store($folder, self::DISK),
            'face_video_path' => $faceVideo->store($folder, self::DISK),
        ];

        try {
            return DB::transaction(function () use ($user, $data, $paths) {
                // Lock this user's row so two submits at the same time cannot both pass the check.
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $this->ensureCanSubmit($lockedUser);

                $verification = $lockedUser->verifications()->create([
                    'full_name' => $data['full_name'],
                    'ic_number' => $data['ic_number'],
                    'liveness_challenge' => $data['liveness_challenge'],
                    'ic_photo_number' => $data['ic_photo_number'] ?? null,
                    'ic_photo_check' => $data['ic_photo_check'] ?? null,
                    'ic_photo_problem' => $data['ic_photo_problem'] ?? null,
                    'status' => Verification::STATUS_PENDING,
                    ...$paths,
                ]);

                $lockedUser->verification_status = User::VERIFICATION_PENDING;
                $lockedUser->save();

                return $verification;
            });
        } catch (Throwable $e) {
            // Saving to the database failed, so remove the files we just saved.
            Storage::disk(self::DISK)->delete(array_values($paths));
            throw $e;
        }
    }

    public function approve(Verification $verification, User $admin): Verification
    {
        return $this->decide($verification, $admin, Verification::STATUS_APPROVED, null);
    }

    public function reject(Verification $verification, User $admin, string $reason): Verification
    {
        return $this->decide($verification, $admin, Verification::STATUS_REJECTED, $reason);
    }

    private function decide(Verification $verification, User $admin, string $decision, ?string $reason): Verification
    {
        if (! $admin->can('review-verifications')) {
            throw new BusinessRuleException('Only a reviewer or super admin can review verifications.', 'NOT_ALLOWED', 403);
        }

        return DB::transaction(function () use ($verification, $admin, $decision, $reason) {
            // Lock the row so two admins clicking at the same time cannot both decide it.
            $locked = Verification::whereKey($verification->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Verification::STATUS_PENDING) {
                throw new BusinessRuleException('This verification has already been reviewed.', 'ALREADY_REVIEWED');
            }

            $locked->status = $decision;
            $locked->reject_reason = $reason;
            $locked->reviewed_by = $admin->id;
            $locked->reviewed_at = now();
            $locked->save();

            $user = $locked->user;
            $user->verification_status = $decision === Verification::STATUS_APPROVED
                ? User::VERIFICATION_VERIFIED
                : User::VERIFICATION_REJECTED;
            $user->save();

            VerificationReviewed::dispatch($locked);

            return $locked;
        });
    }

    private function ensureCanSubmit(User $user): void
    {
        if ($user->isVerified()) {
            throw new BusinessRuleException('Your identity is already verified.', 'ALREADY_VERIFIED');
        }

        $hasPending = $user->verifications()->where('status', Verification::STATUS_PENDING)->exists();
        if ($hasPending) {
            throw new BusinessRuleException(
                'You already have a verification waiting for admin review.',
                'VERIFICATION_PENDING',
            );
        }
    }
}
