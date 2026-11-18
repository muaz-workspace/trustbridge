{{-- PDF receipt for a finished deal (rendered by dompdf: simple HTML + inline CSS only). --}}
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
    h1 { color: #1d4ed8; font-size: 22px; margin: 0; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    td, th { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
    th { background: #f3f4f6; font-size: 10px; text-transform: uppercase; }
    .box { border: 1px solid #e5e7eb; border-radius: 6px; padding: 10px; margin-top: 14px; }
    .amount { font-size: 20px; font-weight: bold; }
    .status { display: inline-block; padding: 3px 8px; border-radius: 10px; background: {{ $deal->status === 'COMPLETED' ? '#dcfce7' : '#fef3c7' }}; }
    .footer { margin-top: 24px; font-size: 9px; color: #6b7280; }
</style>
</head>
<body>
    <table style="margin:0">
        <tr>
            <td style="border:0;padding:0"><h1>TrustBridge</h1><div class="muted">Escrow receipt</div></td>
            <td style="border:0;padding:0;text-align:right">
                <strong>Receipt TB-{{ $deal->code }}</strong><br>
                <span class="muted">Issued {{ now()->timezone('Asia/Kuala_Lumpur')->format('j M Y, g:i A') }}</span>
            </td>
        </tr>
    </table>

    <div class="box">
        <div class="muted">Item</div>
        <div style="font-size:14px;font-weight:bold">{{ $deal->title }}</div>
        <div class="muted">{{ ucfirst($deal->category) }} · {{ str_replace('_', ' ', $deal->item_condition) }} · {{ $deal->inspection_days }}-day inspection</div>
        <div style="margin-top:8px" class="amount">RM{{ number_format((float) $deal->price, 2) }}</div>
        <div style="margin-top:6px"><span class="status">{{ $deal->status === 'COMPLETED' ? 'Completed: paid to the seller' : 'Refunded to the buyer' }}</span></div>
    </div>

    <table>
        <tr><th>Seller</th><th>Buyer</th></tr>
        <tr>
            <td>{{ $deal->seller?->name }}{{ $deal->seller?->isVerified() ? ' (verified)' : '' }}</td>
            <td>{{ $deal->buyer?->name }}{{ $deal->buyer?->isVerified() ? ' (verified)' : '' }}</td>
        </tr>
    </table>

    <table>
        <tr><th colspan="2">Payment</th></tr>
        <tr><td>Paid into escrow</td><td>{{ $deal->paid_at?->timezone('Asia/Kuala_Lumpur')->format('j M Y, g:i A') ?? '-' }}</td></tr>
        <tr><td>Stripe payment reference</td><td>{{ $deal->stripe_payment_intent_id ?? '-' }}</td></tr>
        @if ($deal->shipment)
            <tr><td>Shipped</td><td>{{ $deal->shipment->courier }}, tracking {{ $deal->shipment->tracking_number }}</td></tr>
        @endif
        @if ($deal->stripe_refund_id)
            <tr><td>Stripe refund reference</td><td>{{ $deal->stripe_refund_id }}</td></tr>
        @endif
        @if ($deal->status === 'COMPLETED')
            <tr><td>Seller payout</td><td>{{ $deal->seller_paid_at ? 'Paid '.$deal->seller_paid_at->timezone('Asia/Kuala_Lumpur')->format('j M Y').' (ref '.$deal->seller_payout_reference.')' : 'Pending bank transfer' }}</td></tr>
        @endif
        @if ($deal->dispute)
            <tr><td>Dispute</td><td>{{ str_replace('_', ' ', $deal->dispute->reason) }}; decision: {{ $deal->dispute->decision ?? 'open' }}{{ $deal->dispute->decision_reason ? ' ('.$deal->dispute->decision_reason.')' : '' }}</td></tr>
        @endif
    </table>

    <table>
        <tr><th style="width:28%">When</th><th style="width:22%">Status</th><th style="width:18%">By</th><th>Note</th></tr>
        @foreach ($deal->events as $event)
            <tr>
                <td>{{ $event->created_at->timezone('Asia/Kuala_Lumpur')->format('j M Y, g:i A') }}</td>
                <td>{{ str_replace('_', ' ', $event->to_status) }}</td>
                <td>{{ $event->actor?->name ?? 'System' }}</td>
                <td>{{ $event->note }}</td>
            </tr>
        @endforeach
    </table>

    <div class="footer">
        TrustBridge held the buyer's payment with Stripe until the deal ended. No card details are stored by TrustBridge.
        This is a university project running in Stripe test mode: no real money was moved.
    </div>
</body>
</html>
