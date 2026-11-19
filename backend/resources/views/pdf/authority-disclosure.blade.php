{{--
    CONFIDENTIAL disclosure to the authorities (AuthorityDisclosureService::export). Super admin only, one per recorded request.
    Contains IC data and bank details: never give this file to a buyer, seller or anyone without an official request.
--}}
@php
    use App\Models\AuthorityRequest;
    $tz = 'Asia/Kuala_Lumpur';
    $when = fn ($d) => $d ? $d->timezone($tz)->format('j M Y, g:i A') : '-';
    $words = fn ($s) => ucfirst(str_replace('_', ' ', strtolower((string) $s)));
@endphp
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 26px 30px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
    .banner { background: #b91c1c; color: #fff; padding: 6px 10px; font-weight: bold; letter-spacing: 1px; text-align: center; }
    h1 { color: #0B1F4B; font-size: 18px; margin: 10px 0 0; }
    h2 { font-size: 11.5px; color: #0B1F4B; margin: 14px 0 4px; text-transform: uppercase; letter-spacing: .5px; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; margin-top: 3px; }
    td, th { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
    th { background: #f3f4f6; font-size: 9px; text-transform: uppercase; }
    td.k { width: 30%; color: #4b5563; }
    .ic img { width: 240px; border: 1px solid #d1d5db; }
    .footer { margin-top: 16px; font-size: 8.5px; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 6px; }
</style>
</head>
<body>
    <div class="banner">CONFIDENTIAL · PERSONAL DATA RELEASED TO {{ strtoupper(AuthorityRequest::AGENCIES[$request->agency] ?? $request->agency) }}</div>
    <h1>TrustBridge user data disclosure</h1>
    <div class="muted">Released under the Personal Data Protection Act 2010 exemption for preventing or detecting crime / a court order.</div>

    <h2>Official request</h2>
    <table>
        <tr><td class="k">Authority</td><td>{{ AuthorityRequest::AGENCIES[$request->agency] ?? $request->agency }}</td></tr>
        <tr><td class="k">Police report / court order no.</td><td><strong>{{ $request->report_number }}</strong></td></tr>
        <tr><td class="k">Letter reference</td><td>{{ $request->request_reference }}</td></tr>
        <tr><td class="k">Officer</td><td>{{ $request->officer_name }}{{ $request->officer_id ? ' ('.$request->officer_id.')' : '' }}</td></tr>
        <tr><td class="k">Request received</td><td>{{ $request->received_on->format('j M Y') }}</td></tr>
        <tr><td class="k">Recorded by</td><td>{{ $request->admin?->name ?? '-' }}, {{ $when($request->created_at) }}</td></tr>
        @if ($request->notes)
            <tr><td class="k">Notes</td><td>{{ $request->notes }}</td></tr>
        @endif
    </table>

    <h2>Account</h2>
    @if (! $subject)
        <p>This account was removed completely. TrustBridge no longer holds its personal data (user #{{ $request->subject_user_id }}).</p>
    @else
        <table>
            <tr><td class="k">TrustBridge reference</td><td>TB-USER-{{ $subject->id }}</td></tr>
            <tr><td class="k">Name on account</td><td>{{ $subject->name }}</td></tr>
            <tr><td class="k">Email</td><td>{{ $subject->email }}</td></tr>
            <tr><td class="k">Phone</td><td>{{ \App\Support\Phone::pretty($subject->phone) ?? '-' }}</td></tr>
            <tr><td class="k">Area shared by user</td><td>{{ $subject->location_area ?? '-' }}</td></tr>
            <tr><td class="k">Registered</td><td>{{ $when($subject->created_at) }}</td></tr>
            <tr><td class="k">Account status</td><td>{{ $words($subject->account_status) }}{{ $subject->isDeleted() ? ' (personal data wiped '.$when($subject->account_deleted_at).')' : '' }}</td></tr>
        </table>

        <h2>Identity (MyKad)</h2>
        @if ($verification)
            <table>
                <tr><td class="k">Full name (as on IC)</td><td><strong>{{ $verification->full_name }}</strong></td></tr>
                <tr><td class="k">IC number</td><td><strong>{{ $verification->ic_number }}</strong></td></tr>
                <tr><td class="k">Verification</td><td>{{ $words($verification->status) }}, submitted {{ $when($verification->created_at) }}{{ $verification->reviewer ? ', reviewed by '.$verification->reviewer->name.' on '.$when($verification->reviewed_at) : '' }}</td></tr>
                <tr><td class="k">Face video</td><td>Kept by TrustBridge (15 seconds, liveness challenge: {{ $verification->liveness_challenge }}). Available on further request.</td></tr>
            </table>
            <table class="ic" style="margin-top:6px">
                <tr>
                    <td style="border:0">IC front<br>@if ($icFront)<img src="{{ $icFront }}">@else <span class="muted">File not available</span> @endif</td>
                    <td style="border:0">IC back<br>@if ($icBack)<img src="{{ $icBack }}">@else <span class="muted">File not available</span> @endif</td>
                </tr>
            </table>
        @else
            <p class="muted">No IC submission is held for this account.</p>
        @endif

        <h2>Bank account for payouts</h2>
        <table>
            <tr><td class="k">Bank</td><td>{{ $subject->payout_bank_name ?? '-' }}</td></tr>
            <tr><td class="k">Account holder</td><td>{{ $subject->payout_account_holder ?? '-' }}</td></tr>
            <tr><td class="k">Account number</td><td>{{ $subject->payout_account_number ?? '-' }}</td></tr>
        </table>

        <h2>Deals ({{ $deals->count() }})</h2>
        <table>
            <tr><th>Code</th><th>Item</th><th>Role</th><th>Other party</th><th>Price</th><th>Status</th><th>Created</th></tr>
            @forelse ($deals as $d)
                @php $role = $d->roleOf($subject); $otherParty = $role === 'seller' ? $d->buyer : $d->seller; @endphp
                <tr>
                    <td>{{ $d->code }}</td><td>{{ $d->title }}</td><td>{{ $role ?? 'creator' }}</td>
                    <td>{{ $otherParty ? $otherParty->name.' (TB-USER-'.$otherParty->id.')' : '-' }}</td>
                    <td>RM{{ number_format((float) $d->price, 2) }}</td><td>{{ $words($d->status) }}</td><td>{{ $d->created_at->timezone($tz)->format('j M Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">No deals.</td></tr>
            @endforelse
        </table>

        <h2>Reports against this user ({{ $subject->reportsReceived->count() }})</h2>
        <table>
            <tr><th>Filed</th><th>By</th><th>Reason</th><th>Description</th><th>Outcome</th></tr>
            @forelse ($subject->reportsReceived as $r)
                <tr><td>{{ $when($r->created_at) }}</td><td>{{ $r->reporter?->name ?? '-' }}</td><td>{{ $words($r->reason) }}</td><td>{{ $r->description }}</td><td>{{ $r->outcome ? $words($r->outcome) : $words($r->status) }}</td></tr>
            @empty
                <tr><td colspan="5" class="muted">None.</td></tr>
            @endforelse
        </table>

        <h2>Moderation history</h2>
        <table>
            <tr><th>When</th><th>Action</th><th>By</th><th>Reason</th></tr>
            @forelse ($subject->moderationActions as $m)
                <tr><td>{{ $when($m->created_at) }}</td><td>{{ $words($m->action) }}</td><td>{{ $m->admin?->name ?? '-' }}</td><td>{{ $m->reason }}</td></tr>
            @empty
                <tr><td colspan="4" class="muted">None.</td></tr>
            @endforelse
        </table>
    @endif

    @if ($deal)
        <h2>Deal named in the request: {{ $deal->code }} ({{ $deal->title }})</h2>
        <table>
            <tr><td class="k">Price / status</td><td>RM{{ number_format((float) $deal->price, 2) }} · {{ $words($deal->status) }}</td></tr>
            <tr><td class="k">Seller / buyer</td><td>{{ $deal->seller?->name ?? '-' }} (TB-USER-{{ $deal->seller_id }}) / {{ $deal->buyer?->name ?? '-' }} (TB-USER-{{ $deal->buyer_id }})</td></tr>
            <tr><td class="k">Stripe references</td><td>payment {{ $deal->stripe_payment_intent_id ?? '-' }}{{ $deal->stripe_refund_id ? ', refund '.$deal->stripe_refund_id : '' }}</td></tr>
            <tr><td class="k">Shipping</td><td>{{ $deal->shipment ? $deal->shipment->courier.', tracking '.$deal->shipment->tracking_number : 'Not shipped' }}</td></tr>
            @if ($deal->dispute)
                <tr><td class="k">Dispute</td><td>{{ $words($deal->dispute->reason) }}: {{ $deal->dispute->description }}{{ $deal->dispute->decision ? ' → '.$words($deal->dispute->decision) : '' }}</td></tr>
            @endif
        </table>
        <table>
            <tr><th style="width:24%">When</th><th style="width:20%">Status</th><th style="width:18%">By</th><th>Note</th></tr>
            @foreach ($deal->events as $event)
                <tr><td>{{ $when($event->created_at) }}</td><td>{{ $words($event->to_status) }}</td><td>{{ $event->actor?->name ?? 'System' }}</td><td>{{ $event->note }}</td></tr>
            @endforeach
        </table>
    @endif

    <div class="footer">
        Exported by {{ $admin->name }} on {{ now()->timezone($tz)->format('j M Y, g:i A') }} (export #{{ $request->export_count }} for this request).
        This release is recorded in TrustBridge's IC access log. Use only for the investigation named above; do not share further.
        University project: dummy IC data and Stripe test mode only.
    </div>
</body>
</html>
