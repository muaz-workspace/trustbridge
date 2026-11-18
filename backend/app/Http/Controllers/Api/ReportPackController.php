<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\User;
use App\Models\UserReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/files/report-packs/{deal}/{user}?signature=...  - "Police report pack" PDF.
 *
 * For a party whose deal went wrong (disputed or refunded), to take to the police (e.g. CCID) or attach to a report.
 * It proves what happened in the deal: timeline, shipping, dispute, outcome, and a case reference.
 *
 * PDPA: it never contains the other party's IC, phone, email or bank details. Instead it tells the authorities
 * how to ask TrustBridge for them officially (see AuthorityRequest + the admin "Authority request" action).
 */
class ReportPackController extends Controller
{
    /** The pack exists when something went wrong: a dispute was raised, or the buyer was refunded. */
    public static function isAvailable(Deal $deal): bool
    {
        return $deal->status === Deal::STATUS_REFUNDED || $deal->dispute()->exists();
    }

    public static function caseReference(Deal $deal): string
    {
        return 'TB-CASE-'.$deal->code;
    }

    /** Signed 60-minute link for one party (the link only works for the user it was made for). */
    public static function signedUrl(Deal $deal, User $viewer): string
    {
        return URL::temporarySignedRoute('files.report-pack', now()->addMinutes(60), ['deal' => $deal->id, 'user' => $viewer->id]);
    }

    public function show(Deal $deal, User $user): Response
    {
        abort_unless($deal->isParty($user) && self::isAvailable($deal), 404);

        $deal->load(['seller', 'buyer', 'shipment', 'dispute.evidence', 'events.actor', 'photos']);
        $other = $deal->roleOf($user) === 'buyer' ? $deal->seller : $deal->buyer;

        return Pdf::loadView('pdf.report-pack', [
            'deal' => $deal,
            'viewer' => $user,
            'viewerRole' => $deal->roleOf($user),
            'other' => $other,
            'otherRole' => $deal->roleOf($user) === 'buyer' ? 'seller' : 'buyer',
            'otherRating' => $other?->ratingSummary(),
            'myReports' => UserReport::where('reporter_id', $user->id)->where('reported_user_id', $other?->id)->get(),
            'caseRef' => self::caseReference($deal),
            'contact' => config('trustbridge.authority_contact'),
        ])->setPaper('a4')->download("TrustBridge-report-pack-{$deal->code}.pdf");
    }
}
