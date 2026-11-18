{{--
    "Police report pack" for a party of a disputed / refunded deal (ReportPackController).
    PDPA: no IC, phone, email or bank details of the other party. Authorities ask TrustBridge for those officially.
    Rendered by dompdf: simple HTML + inline CSS only.
--}}
@php
    $tz = 'Asia/Kuala_Lumpur';
    $when = fn ($d) => $d ? $d->timezone($tz)->format('j M Y, g:i A') : '-';
    $words = fn ($s) => ucfirst(str_replace('_', ' ', strtolower((string) $s)));
    $ref = fn ($u) => $u ? 'TB-USER-'.$u->id : '-';
@endphp
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1f2937; }
    h1 { color: #0B1F4B; font-size: 20px; margin: 0; }
    h2 { font-size: 12px; color: #0B1F4B; margin: 16px 0 4px; text-transform: uppercase; letter-spacing: .5px; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; margin-top: 4px; }
    td, th { padding: 5px 7px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
    th { background: #f3f4f6; font-size: 9.5px; text-transform: uppercase; }
    td.k { width: 32%; color: #4b5563; }
    .case { border: 2px solid #1d4ed8; border-radius: 6px; padding: 10px; margin-top: 12px; }
    .case .ref { font-size: 18px; font-weight: bold; color: #1d4ed8; }
    .authority { border: 1px solid #b45309; background: #fff7ed; border-radius: 6px; padding: 10px; margin-top: 16px; }
    .footer { margin-top: 18px; font-size: 8.5px; color: #6b7280; }
</style>
</head>
<body>
    <table style="margin:0">
        <tr>
            <td style="border:0;padding:0"><h1>TrustBridge</h1><div class="muted">Deal report pack (for a police report or complaint)</div></td>
            <td style="border:0;padding:0;text-align:right" class="muted">
                Generated {{ now()->timezone($tz)->format('j M Y, g:i A') }}<br>
                Prepared for {{ $viewer->name }} ({{ $viewerRole }}, {{ $ref($viewer) }})
            </td>
        </tr>
    </table>

    <div class="case">
        <div class="muted">Case reference</div>
        <div class="ref">{{ $caseRef }}</div>
        <div>Deal {{ $deal->code }} · {{ $deal->title }} · RM{{ number_format((float) $deal->price, 2) }} · status: <strong>{{ $words($deal->status) }}</strong></div>
    </div>

    <h2>The other party ({{ $otherRole }})</h2>
    <table>
        <tr><td class="k">Name shown in TrustBridge</td><td>{{ $other?->name ?? '-' }}</td></tr>
        <tr><td class="k">TrustBridge reference</td><td>{{ $ref($other) }}</td></tr>
        <tr><td class="k">Identity verified</td><td>{{ $other?->isVerified() ? 'Yes: MyKad and face video checked by TrustBridge staff' : 'No' }}</td></tr>
        <tr><td class="k">Account status now</td><td>{{ $words($other?->account_status) }}{{ $other?->isDeleted() ? ' (account deleted)' : '' }}</td></tr>
        <tr><td class="k">Member since</td><td>{{ $other?->created_at?->timezone($tz)->format('j M Y') ?? '-' }}</td></tr>
        <tr><td class="k">Rating</td><td>{{ $otherRating && $otherRating['average'] !== null ? $otherRating['average'].' / 5 from '.$otherRating['count'].' review(s)' : 'No reviews' }}</td></tr>
    </table>
    <div class="muted" style="margin-top:4px">Personal data such as IC number, phone, email and bank details is not included (Personal Data Protection Act 2010). See "For the authorities" below.</div>

    <h2>Deal</h2>
    <table>
        <tr><td class="k">Item</td><td>{{ $deal->title }} ({{ $words($deal->category) }}, {{ $words($deal->item_condition) }})</td></tr>
        <tr><td class="k">Description agreed</td><td>{{ $deal->description ?: '-' }}</td></tr>
        <tr><td class="k">Price</td><td>RM{{ number_format((float) $deal->price, 2) }}</td></tr>
        <tr><td class="k">Item photos in the deal</td><td>{{ $deal->photos->count() }}</td></tr>
        <tr><td class="k">Paid into escrow</td><td>{{ $when($deal->paid_at) }}{{ $deal->stripe_payment_intent_id ? ' (Stripe ref '.$deal->stripe_payment_intent_id.')' : '' }}</td></tr>
        <tr><td class="k">Shipping</td><td>{{ $deal->shipment ? $deal->shipment->courier.', tracking '.$deal->shipment->tracking_number.', '.$when($deal->shipment->shipped_at) : 'Not shipped' }}</td></tr>
        @if ($deal->stripe_refund_id)
            <tr><td class="k">Refund</td><td>Refunded in full to the buyer (Stripe ref {{ $deal->stripe_refund_id }})</td></tr>
        @endif
    </table>

    @if ($deal->dispute)
        <h2>Dispute</h2>
        <table>
            <tr><td class="k">Raised</td><td>{{ $when($deal->dispute->created_at) }}, reason: {{ $words($deal->dispute->reason) }}</td></tr>
            <tr><td class="k">Buyer's complaint</td><td>{{ $deal->dispute->description }}</td></tr>
            <tr><td class="k">Seller's response</td><td>{{ $deal->dispute->seller_response ?: 'No response' }}</td></tr>
            <tr><td class="k">Evidence photos</td><td>{{ $deal->dispute->evidence->count() }} (kept by TrustBridge)</td></tr>
            <tr><td class="k">Decision</td><td>{{ $deal->dispute->decision ? ($deal->dispute->decision === 'refund' ? 'Refund to buyer' : 'Release to seller').' on '.$when($deal->dispute->decided_at) : 'Not decided yet' }}</td></tr>
            @if ($deal->dispute->decision_reason)
                <tr><td class="k">Reason given</td><td>{{ $deal->dispute->decision_reason }}</td></tr>
            @endif
        </table>
    @endif

    @if ($myReports->isNotEmpty())
        <h2>Your reports about this user</h2>
        <table>
            <tr><th style="width:26%">Filed</th><th style="width:18%">Reason</th><th>Status</th></tr>
            @foreach ($myReports as $r)
                <tr><td>{{ $when($r->created_at) }}</td><td>{{ $words($r->reason) }}</td><td>{{ $words($r->status) }}{{ $r->outcome ? ': '.$words($r->outcome) : '' }}</td></tr>
            @endforeach
        </table>
    @endif

    <h2>Timeline</h2>
    <table>
        <tr><th style="width:26%">When</th><th style="width:20%">Status</th><th style="width:18%">By</th><th>Note</th></tr>
        @foreach ($deal->events as $event)
            <tr>
                <td>{{ $when($event->created_at) }}</td>
                <td>{{ $words($event->to_status) }}</td>
                <td>{{ $event->actor?->name ?? 'System' }}</td>
                <td>{{ $event->note }}</td>
            </tr>
        @endforeach
    </table>

    <div class="authority">
        <strong>For the authorities (PDRM, CCID, MCMC or a court)</strong><br>
        Both parties of this deal verified their identity with TrustBridge (MyKad photos and a face video).
        TrustBridge also keeps the payment, shipping and dispute records and the evidence photos.
        These are released only to the authorities, on an official written request, by contacting
        {{ $contact }}: <strong>{{ $caseRef }}</strong>. Every release is recorded.
    </div>

    <div class="footer">
        Generated by TrustBridge for one of the two parties of this deal. Times are Malaysia time (UTC+8).
        This is a university project running in Stripe test mode: no real money was moved.
    </div>
</body>
</html>
