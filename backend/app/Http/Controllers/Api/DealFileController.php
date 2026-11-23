<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DealMessage;
use App\Models\DealPhoto;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\PoliceReport;
use App\Models\Shipment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves deal-related private photos to the app through SIGNED links:
 *   GET /api/files/deal-photos/{photo}?expires=...&signature=...
 *   GET /api/files/shipments/{shipment}?...
 *   GET /api/files/dispute-evidence/{evidence}?...
 *
 * There is no token check here: the URL itself is the permission. DealResource only creates
 * these links for users allowed to see the deal, and the 'signed' middleware rejects a link
 * that was changed or has expired (60 minutes). This lets the Android image loader (Coil)
 * show photos from a plain URL.
 */
class DealFileController extends Controller
{
    public function dealPhoto(DealPhoto $photo): BinaryFileResponse
    {
        return $this->serve($photo->path);
    }

    /** The buyer's unboxing video (signed link; DealResource decides who gets it). Range requests work, so the player can seek. */
    public function unboxingVideo(Shipment $shipment): BinaryFileResponse
    {
        return $this->serve($shipment->unboxing_video_path);
    }

    public function shipmentProof(Shipment $shipment): BinaryFileResponse
    {
        return $this->serve($shipment->proof_photo_path);
    }

    /** Photo of the parcel the buyer sent back ("refund after return"). */
    public function returnProof(Dispute $dispute): BinaryFileResponse
    {
        return $this->serve($dispute->return_proof_photo_path);
    }

    /** A photo sent in a deal chat. */
    public function chatPhoto(DealMessage $message): BinaryFileResponse
    {
        return $this->serve($message->photo_path);
    }

    /** A police report / result uploaded during a police hold (photo or PDF). */
    public function policeReport(PoliceReport $report): BinaryFileResponse
    {
        return $this->serve($report->file_path);
    }

    public function disputeEvidence(DisputeEvidence $evidence): BinaryFileResponse
    {
        return $this->serve($evidence->path);
    }

    private function serve(?string $path): BinaryFileResponse
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
