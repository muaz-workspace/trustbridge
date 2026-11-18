<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/files/receipts/{deal}?signature=... - PDF receipt of a finished deal.
 * Signed link (like the photos): DealResource only gives it to the two parties, and the admin
 * Transactions page creates its own. Only COMPLETED and REFUNDED deals have a receipt.
 */
class ReceiptController extends Controller
{
    public const STATUSES = [Deal::STATUS_COMPLETED, Deal::STATUS_REFUNDED];

    public function show(Deal $deal): Response
    {
        abort_unless(in_array($deal->status, self::STATUSES, true), 404);

        $deal->load(['seller', 'buyer', 'shipment', 'dispute', 'events.actor']);

        return Pdf::loadView('receipts.deal', ['deal' => $deal])
            ->setPaper('a4')
            ->download("TrustBridge-receipt-{$deal->code}.pdf");
    }

    public static function signedUrl(Deal $deal): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('files.receipt', now()->addMinutes(60), ['deal' => $deal->id]);
    }
}
