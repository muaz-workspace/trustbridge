<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DealMessage;
use App\Models\DealPhoto;
use App\Models\DetailRequest;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\PoliceReport;
use App\Models\Shipment;
use App\Models\User;
use App\Models\UserReportPhoto;
use App\Models\Verification;
use App\Services\IcAccessLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves private files (IC images, face videos, deal photos, shipping proof, dispute evidence)
 * to logged-in ADMINS only.
 * The files live in storage/app/private, which has no public URL.
 */
class PrivateFileController extends Controller
{
    /** Which column holds the path for each file type in the URL. */
    private const VERIFICATION_FILES = [
        'ic-front' => 'ic_front_path',
        'ic-back' => 'ic_back_path',
        'face-video' => 'face_video_path',
    ];

    /** Deal-related files: URL type => [model, column holding the path]. */
    public const DEAL_FILES = [
        'deal-photos' => [DealPhoto::class, 'path'],
        'shipments' => [Shipment::class, 'proof_photo_path'],
        'unboxing-videos' => [Shipment::class, 'unboxing_video_path'],              // buyer's unboxing video
        'dispute-evidence' => [DisputeEvidence::class, 'path'],
        'return-proofs' => [Dispute::class, 'return_proof_photo_path'], // parcel the buyer sent back
        'police-reports' => [PoliceReport::class, 'file_path'],          // police hold uploads
        'chat-photos' => [DealMessage::class, 'photo_path'],              // photos in a deal chat
        'detail-police' => [DetailRequest::class, 'police_report_path'],  // police report for a stage-2 details request
        'report-photos' => [UserReportPhoto::class, 'path'],
    ];

    /**
     * Files only some staff roles may open (the Gate each needs). Types not listed: any staff member.
     * Police and chat material is for the people who decide disputes; a stage-2 details request police
     * report goes with IC disclosure (super only); user-report photos belong to report handling.
     */
    public const DEAL_FILE_GATES = [
        'return-proofs' => 'move-money',
        'police-reports' => 'move-money',
        'chat-photos' => 'move-money',
        'detail-police' => 'disclose-to-authorities',
        'report-photos' => 'resolve-reports',
    ];

    /** May this staff member open this kind of file? Also used to hide links they could not open. */
    public static function canOpen(?User $user, string $type): bool
    {
        if (! $user?->isAdmin() || ! isset(self::DEAL_FILES[$type])) {
            return false;
        }

        return ! isset(self::DEAL_FILE_GATES[$type]) || $user->can(self::DEAL_FILE_GATES[$type]);
    }

    /** GET /admin/private/{type}/{id}, e.g. /admin/private/dispute-evidence/12 */
    public function dealFile(Request $request, string $type, int $id): BinaryFileResponse
    {
        abort_unless(isset(self::DEAL_FILES[$type]), 404);
        abort_unless(self::canOpen($request->user(), $type), 403);

        [$model, $column] = self::DEAL_FILES[$type];

        return $this->serve($model::findOrFail($id)->{$column});
    }

    /** GET /admin/private/verifications/{verification}/{file} */
    public function verification(Request $request, Verification $verification, string $file, IcAccessLogger $logger): BinaryFileResponse
    {
        // IC photos and face videos: only staff who review verifications (finance does not need them).
        abort_unless($request->user()?->can('review-verifications'), 403);
        abort_unless(isset(self::VERIFICATION_FILES[$file]), 404);

        // e.g. "opened_ic_front" in the IC access log (a video's many range requests count once, see IcAccessLogger)
        $logger->record($request->user(), $verification->user_id, 'opened_'.str_replace('-', '_', $file), $verification);

        return $this->serve($verification->{self::VERIFICATION_FILES[$file]});
    }

    private function serve(?string $path): BinaryFileResponse
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        // response()->file() supports "Range" requests, so the browser can seek in the video.
        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
