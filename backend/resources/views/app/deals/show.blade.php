@extends('layouts.app')
@section('title', $d['title'])

@use('App\Support\WebDeal')
@php
    $a = $d['available_actions'];
    $role = $d['my_role'];
    $status = $d['status'];
    $dispute = $d['dispute'] ?? null;
    $shipment = $d['shipment'] ?? null;
    // Progress: how many of the five steps are done (joined, paid, shipped, checked, finished)
    $done = ['PENDING_ACCEPTANCE' => 0, 'AWAITING_PAYMENT' => 1, 'PAYMENT_PENDING' => 1, 'FUNDS_HELD' => 2, 'SHIPPED' => 3,
        'DISPUTED' => 3, 'RETURN_REQUESTED' => 3, 'RETURN_SHIPPED' => 3, 'COMPLETED' => 5, 'REFUNDED' => 5, 'CANCELLED' => 0][$status] ?? 0;
    $steps = ['Both joined', 'Paid to Stripe', 'Shipped', 'Buyer checked', $status === 'REFUNDED' ? 'Refunded' : 'Paid to seller'];
    $reasons = ['not_received' => 'Not received', 'not_as_described' => 'Not as described', 'damaged' => 'Damaged', 'fake' => 'Fake or counterfeit', 'other' => 'Other'];
    $outcomes = ['refund' => 'Refund the buyer', 'release' => 'Release the money to the seller', 'refund_after_return' => 'Refund after the item is sent back'];
@endphp

@section('content')
<div class="page-head">
    <div>
        <p class="muted small">Deal {{ $d['code'] }} · {{ $role === 'seller' ? 'You are selling' : 'You are buying' }}</p>
        <h1>{{ $d['title'] }}</h1>
    </div>
    <div class="row-end">
        <div class="deal-price-small">@include('app.partials.money', ['amount' => $d['price']])</div>
        @include('app.partials.status', ['status' => $status])
    </div>
</div>

@if ($payment === 'returned' && in_array($status, ['AWAITING_PAYMENT', 'PAYMENT_PENDING'], true))
    <p class="notice notice-held" role="status">Waiting for Stripe to confirm your payment. This page changes to "Funds held" when Stripe tells us, usually within a minute. <a href="{{ route('app.deals.show', $deal) }}">Refresh</a></p>
@elseif ($payment === 'cancelled' && in_array($status, ['AWAITING_PAYMENT', 'PAYMENT_PENDING'], true))
    <p class="notice" role="status">You closed the Stripe page. Nothing was charged. You can pay again below.</p>
@endif

@if ($status !== 'CANCELLED')
    <ol class="track" aria-label="Progress">
        @foreach ($steps as $i => $label)
            <li class="{{ $i < $done ? 'done' : '' }} {{ $i === $done - 1 ? 'now' : '' }}" @if($i === $done - 1) aria-current="step" @endif>{{ $label }}</li>
        @endforeach
    </ol>
@endif

{{-- ===== What to do now ===== --}}
<section class="block" id="now">
    <h2>What to do now</h2>
    <p>{{ WebDeal::nextStep($d) }}
        @if ($d['ship_by'] ?? null) Ship by {{ WebDeal::date($d['ship_by']) }}, or the buyer is refunded automatically. @endif
        @if ($d['auto_release_at'] ?? null) If the buyer does nothing, the money is released on {{ WebDeal::date($d['auto_release_at']) }}. @endif
        @if (($d['return_due_at'] ?? null) && $status === 'RETURN_REQUESTED') Send it back by {{ WebDeal::date($d['return_due_at']) }}. @endif
        @if (($d['return_check_ends_at'] ?? null) && $status === 'RETURN_SHIPPED') The seller has until {{ WebDeal::date($d['return_check_ends_at']) }} to check it. @endif
    </p>

    @if ($status === 'PENDING_ACCEPTANCE')
        <dl class="facts gap-top">
            <dt>Code</dt><dd><strong class="code">{{ $d['code'] }}</strong></dd>
            <dt>Link</dt><dd><a href="{{ $d['share_url'] }}">{{ $d['share_url'] }}</a></dd>
        </dl>
        <p class="muted small">Send the code or the link to the {{ $d['open_role'] }}. They join in the app or on this website.</p>
    @endif

    @if (in_array('pay', $a, true))
        <form method="POST" action="{{ route('app.deals.pay', $deal) }}" class="form step-form">
            @csrf
            <p>Stripe holds your money. The seller gets it only after you confirm the item is OK, or an admin decides a dispute.</p>
            <div class="field">
                <label for="pay-password">Your password</label>
                <input id="pay-password" name="password" type="password" autocomplete="current-password" required>
                <span class="hint">Asked before every payment, like the fingerprint in the app.</span>
            </div>
            <div class="actions"><button type="submit" class="btn">Pay RM {{ number_format((float) $d['price'], 2) }} with Stripe</button></div>
        </form>
    @endif

    @if (in_array('ship', $a, true))
        <form method="POST" action="{{ route('app.deals.ship', $deal) }}" enctype="multipart/form-data" class="form step-form">
            @csrf
            <div class="field-row">
                <div class="field">
                    <label for="courier">Courier</label>
                    <input id="courier" name="courier" value="{{ old('courier') }}" placeholder="J&T, Pos Laju, Ninja Van" required maxlength="50">
                </div>
                <div class="field">
                    <label for="tracking_number">Tracking number</label>
                    <input id="tracking_number" name="tracking_number" value="{{ old('tracking_number') }}" required maxlength="100" pattern="[A-Za-z0-9\-]+">
                </div>
            </div>
            <div class="field">
                <label for="proof_photo">Photo of the parcel or the courier receipt</label>
                <input id="proof_photo" name="proof_photo" type="file" accept="image/jpeg,image/png" required>
            </div>
            <div class="field">
                <label for="serial_number">Serial number or IMEI (optional)</label>
                <input id="serial_number" name="serial_number" value="{{ old('serial_number') }}" maxlength="64">
                <span class="hint">Helps the admin if the buyer says a different item arrived.</span>
            </div>
            <div class="actions"><button type="submit" class="btn">Mark as shipped</button></div>
        </form>
    @endif

    @if (in_array('record_unboxing', $a, true))
        <form method="POST" action="{{ route('app.deals.unboxing', $deal) }}" enctype="multipart/form-data" class="form form-wide step-form recorder" data-recorder data-back="{{ route('app.deals.show', $deal) }}">
            @csrf
            <p>Record the parcel being opened, from the sealed box to the item working. This is needed before you confirm or report a problem.
                The video is recorded here with your camera; you cannot pick a file. It stays private: the seller sees it only if there is a dispute.</p>
            <video data-preview playsinline muted></video>
            <p><span class="rec-time" data-time>0:00</span> <span class="muted small">of 5:00 at most</span></p>
            <div class="actions">
                <button type="button" class="btn" data-start>Start camera and record</button>
                <button type="button" class="btn btn-quiet" data-stop hidden>Stop</button>
                <button type="submit" class="btn" data-upload hidden>Upload video</button>
                <button type="button" class="link-button" data-again hidden>Record again</button>
            </div>
            <p class="muted small" data-rec-status role="status"></p>
            <noscript><p class="notice notice-error">Turn on JavaScript to record the unboxing video, or use the app.</p></noscript>
        </form>
    @endif

    @if (in_array('confirm', $a, true))
        <form method="POST" action="{{ route('app.deals.confirm', $deal) }}" class="form step-form">
            @csrf
            <p><strong>Is the item OK?</strong> Confirming releases the money to the seller. This cannot be undone.</p>
            <div class="field">
                <label for="confirm-password">Your password</label>
                <input id="confirm-password" name="password" type="password" autocomplete="current-password" required>
            </div>
            <div class="actions"><button type="submit" class="btn">Yes, release payment</button></div>
        </form>
    @endif

    @if (in_array('dispute', $a, true))
        <details class="more">
            <summary>Report a problem instead</summary>
            <form method="POST" action="{{ route('app.deals.dispute', $deal) }}" enctype="multipart/form-data" class="form">
                @csrf
                <p>The money stays held while an admin looks at both sides.</p>
                <div class="field">
                    <label for="reason">What is wrong?</label>
                    <select id="reason" name="reason" required>
                        @foreach ($reasons as $value => $label)<option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="description">Explain what happened</label>
                    <textarea id="description" name="description" required maxlength="2000">{{ old('description') }}</textarea>
                </div>
                <div class="field">
                    <label for="evidence">Photos (up to 5, optional)</label>
                    <input id="evidence" name="evidence[]" type="file" accept="image/jpeg,image/png" multiple>
                </div>
                <div class="actions"><button type="submit" class="btn btn-danger">Report problem</button></div>
            </form>
        </details>
    @endif

    @if (in_array('respond', $a, true) && $dispute)
        <form method="POST" action="{{ route('app.disputes.respond', $dispute['id']) }}" enctype="multipart/form-data" class="form step-form">
            @csrf
            <div class="field">
                <label for="response">Your side</label>
                <textarea id="response" name="response" required maxlength="2000">{{ old('response') }}</textarea>
            </div>
            <div class="field">
                <label for="respond-evidence">Photos (up to 5, optional)</label>
                <input id="respond-evidence" name="evidence[]" type="file" accept="image/jpeg,image/png" multiple>
            </div>
            <div class="actions"><button type="submit" class="btn">Send to the admin</button></div>
        </form>
    @endif

    @if (in_array('answer_request', $a, true) && $dispute)
        @foreach ($dispute['requests'] as $r)
            @if (! $r['answered_at'])
                <form method="POST" action="{{ route('app.evidence.answer', $r['id']) }}" enctype="multipart/form-data" class="form step-form">
                    @csrf
                    <p><strong>The admin asks:</strong> {{ $r['question'] }}</p>
                    <div class="field">
                        <label for="answer-{{ $r['id'] }}">Your answer</label>
                        <textarea id="answer-{{ $r['id'] }}" name="answer" required maxlength="2000"></textarea>
                    </div>
                    <div class="field">
                        <label for="answer-ev-{{ $r['id'] }}">Photos (up to 5, optional)</label>
                        <input id="answer-ev-{{ $r['id'] }}" name="evidence[]" type="file" accept="image/jpeg,image/png" multiple>
                    </div>
                    <div class="actions"><button type="submit" class="btn">Send answer</button></div>
                </form>
            @endif
        @endforeach
    @endif

    @if (in_array('police_upload', $a, true) && $dispute)
        <form method="POST" action="{{ route('app.disputes.police', $dispute['id']) }}" enctype="multipart/form-data" class="form step-form">
            @csrf
            <p>The admin is holding the money until the police report is in. {{ $dispute['police_hold']['note'] ?? '' }}</p>
            <fieldset class="field">
                <legend>Document</legend>
                <div class="choice">
                    <label><input type="radio" name="kind" value="report" checked> Police report</label>
                    <label><input type="radio" name="kind" value="result"> Police result</label>
                </div>
            </fieldset>
            <div class="field">
                <label for="report_number">Report number</label>
                <input id="report_number" name="report_number" required maxlength="60">
            </div>
            <div class="field">
                <label for="police-file">File (photo or PDF)</label>
                <input id="police-file" name="file" type="file" accept="image/jpeg,image/png,application/pdf" required>
            </div>
            <div class="field">
                <label for="police-note">Note (optional)</label>
                <textarea id="police-note" name="note" maxlength="1000"></textarea>
            </div>
            <div class="actions"><button type="submit" class="btn">Upload</button></div>
        </form>
    @endif

    @if (in_array('return', $a, true))
        <form method="POST" action="{{ route('app.deals.return', $deal) }}" enctype="multipart/form-data" class="form step-form">
            @csrf
            <p>The admin decided: refund after you send the item back to the seller.</p>
            <div class="field-row">
                <div class="field">
                    <label for="ret-courier">Courier</label>
                    <input id="ret-courier" name="courier" required maxlength="50">
                </div>
                <div class="field">
                    <label for="ret-tracking">Tracking number</label>
                    <input id="ret-tracking" name="tracking_number" required maxlength="100" pattern="[A-Za-z0-9\-]+">
                </div>
            </div>
            <div class="field">
                <label for="ret-photo">Photo of the parcel or the courier receipt</label>
                <input id="ret-photo" name="proof_photo" type="file" accept="image/jpeg,image/png" required>
            </div>
            <div class="actions"><button type="submit" class="btn">Item sent back</button></div>
        </form>
    @endif

    @if (in_array('confirm_return', $a, true))
        <form method="POST" action="{{ route('app.deals.return.received', $deal) }}" class="form step-form">
            @csrf
            <p>Did the item come back as you sent it? Confirming refunds the buyer.</p>
            <div class="actions"><button type="submit" class="btn">Yes, it came back OK</button></div>
        </form>
    @endif

    @if (in_array('return_problem', $a, true))
        <details class="more">
            <summary>Something is wrong with the returned item</summary>
            <form method="POST" action="{{ route('app.deals.return.problem', $deal) }}" enctype="multipart/form-data" class="form">
                @csrf
                <div class="field">
                    <label for="rp-desc">What is wrong?</label>
                    <textarea id="rp-desc" name="description" required maxlength="2000"></textarea>
                </div>
                <div class="field">
                    <label for="rp-ev">Photos (up to 5, optional)</label>
                    <input id="rp-ev" name="evidence[]" type="file" accept="image/jpeg,image/png" multiple>
                </div>
                <div class="actions"><button type="submit" class="btn btn-danger">Report problem</button></div>
            </form>
        </details>
    @endif

    @if (in_array('review', $a, true))
        <form method="POST" action="{{ route('app.deals.review', $deal) }}" class="form step-form">
            @csrf
            <fieldset class="field">
                <legend>Rate the {{ $role === 'buyer' ? 'seller' : 'buyer' }}</legend>
                <div class="choice">
                    @for ($i = 5; $i >= 1; $i--)
                        <label><input type="radio" name="rating" value="{{ $i }}" required> {{ $i }}</label>
                    @endfor
                </div>
            </fieldset>
            <div class="field">
                <label for="comment">Comment (optional)</label>
                <textarea id="comment" name="comment" maxlength="500"></textarea>
            </div>
            <div class="actions"><button type="submit" class="btn">Send rating</button></div>
        </form>
    @endif

    @if (in_array('cancel', $a, true))
        <details class="more">
            <summary>Cancel this deal</summary>
            <form method="POST" action="{{ route('app.deals.cancel', $deal) }}" class="form">
                @csrf
                @if ($status === 'FUNDS_HELD')<p>The buyer gets a full refund from Stripe.</p>@endif
                <div class="field">
                    <label for="cancel-reason">Reason (optional)</label>
                    <textarea id="cancel-reason" name="reason" maxlength="500"></textarea>
                </div>
                <div class="actions"><button type="submit" class="btn btn-danger">Cancel deal</button></div>
            </form>
        </details>
    @endif
</section>

{{-- ===== Dispute ===== --}}
@if ($dispute)
    <section class="block">
        <h2>Dispute</h2>
        <dl class="facts">
            <dt>Problem</dt><dd>{{ $reasons[$dispute['reason']] ?? $dispute['reason'] }}</dd>
            <dt>Buyer says</dt><dd>{{ $dispute['description'] }}</dd>
            <dt>Seller says</dt><dd>{{ $dispute['seller_response'] ?? 'No answer yet' }}</dd>
            @if ($dispute['decision'])
                <dt>Admin decided</dt><dd>{{ $outcomes[$dispute['decision']] ?? $dispute['decision'] }}. {{ $dispute['decision_reason'] }}</dd>
            @endif
            @if ($dispute['return'])
                <dt>Sent back</dt><dd>{{ $dispute['return']['courier'] }}, <a href="{{ $dispute['return']['tracking_url'] }}" target="_blank" rel="noopener">{{ $dispute['return']['tracking_number'] }}</a>, {{ WebDeal::date($dispute['return']['shipped_at']) }}</dd>
            @endif
            @if ($dispute['return_problem'])
                <dt>Problem with the return</dt><dd>{{ $dispute['return_problem'] }}</dd>
            @endif
            @foreach ($dispute['requests'] as $r)
                @if ($r['answered_at'])
                    <dt>Admin asked</dt><dd>{{ $r['question'] }}<br><span class="muted">You answered:</span> {{ $r['answer'] }}</dd>
                @endif
            @endforeach
        </dl>
        @if (count($dispute['evidence']))
            <div class="thumbs">
                @foreach ($dispute['evidence'] as $e)
                    <a href="{{ $e['url'] }}" target="_blank" rel="noopener"><img src="{{ $e['url'] }}" alt="Evidence from the {{ $e['from'] }}" loading="lazy" width="120" height="120"></a>
                @endforeach
            </div>
        @endif

        @if ($status === 'DISPUTED')
            <div class="step-form">
                @php($ag = $d['agreement'])
                @if ($ag && $ag['status'] === 'accepted')
                    <p class="notice notice-ok">Both of you agreed: {{ $outcomes[$ag['outcome']] }}. The admin still makes the final decision.</p>
                @elseif ($ag && $ag['status'] === 'pending')
                    <p>{{ $ag['proposed_by_me'] ? 'You proposed' : 'The other party proposes' }}: <strong>{{ $outcomes[$ag['outcome']] }}</strong>{{ $ag['note'] ? '. "'.$ag['note'].'"' : '' }}</p>
                    <div class="actions">
                        @if ($ag['proposed_by_me'])
                            <form method="POST" action="{{ route('app.agreements.answer', [$ag['id'], 'withdraw']) }}">@csrf<button class="btn btn-quiet btn-small">Withdraw</button></form>
                        @else
                            <form method="POST" action="{{ route('app.agreements.answer', [$ag['id'], 'accept']) }}">@csrf<button class="btn btn-small">Accept</button></form>
                            <form method="POST" action="{{ route('app.agreements.answer', [$ag['id'], 'decline']) }}">@csrf<button class="btn btn-quiet btn-small">Decline</button></form>
                        @endif
                    </div>
                @else
                    <details class="more">
                        <summary>Agree on an outcome with the other party</summary>
                        <form method="POST" action="{{ route('app.deals.agreements', $deal) }}" class="form">
                            @csrf
                            <div class="field">
                                <label for="outcome">Outcome</label>
                                <select id="outcome" name="outcome" required>
                                    @foreach ($outcomes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                            </div>
                            <div class="field">
                                <label for="ag-note">Note (optional)</label>
                                <textarea id="ag-note" name="note" maxlength="500"></textarea>
                            </div>
                            <div class="actions"><button type="submit" class="btn btn-quiet">Propose</button></div>
                        </form>
                    </details>
                @endif
            </div>
        @endif
    </section>
@endif

{{-- ===== Chat ===== --}}
@if ($d['chat_open'])
    <section class="block" id="chat">
        <div class="block-head"><h2>Chat</h2><span class="muted small">Only you, the other party and the admin can read it</span></div>
        <div class="chat" data-chat="{{ route('app.deals.chat', $deal) }}" aria-live="polite">
            @include('app.deals.partials.messages')
        </div>
        @if ($canSend)
            <form method="POST" action="{{ route('app.deals.chat', $deal) }}" enctype="multipart/form-data" class="chat-form">
                @csrf
                <div class="field grow">
                    <label for="body" class="visually-hidden">Message</label>
                    <textarea id="body" name="body" maxlength="2000" placeholder="Write a message"></textarea>
                </div>
                <div class="field">
                    <label for="chat-photo" class="visually-hidden">Photo</label>
                    <input id="chat-photo" name="photo" type="file" accept="image/jpeg,image/png" class="small">
                </div>
                <button type="submit" class="btn">Send</button>
            </form>
        @else
            <p class="muted small">This deal is finished, so the chat is read-only.</p>
        @endif
    </section>
@endif

{{-- ===== Item and parties ===== --}}
<section class="block">
    <h2>Item</h2>
    <dl class="facts">
        <dt>Category</dt><dd>{{ ucfirst($d['category']) }}</dd>
        <dt>Condition</dt><dd>{{ ucfirst(str_replace('_', ' ', $d['item_condition'])) }}</dd>
        <dt>Buyer checks it for</dt><dd>{{ $d['inspection_days'] }} {{ \Illuminate\Support\Str::plural('day', $d['inspection_days']) }} after shipping</dd>
        @if ($d['description'])<dt>Description</dt><dd>{{ $d['description'] }}</dd>@endif
    </dl>
    @if (count($d['photos'] ?? []))
        <div class="thumbs">
            @foreach ($d['photos'] as $photo)
                <a href="{{ $photo['url'] }}" target="_blank" rel="noopener"><img src="{{ $photo['url'] }}" alt="Photo of {{ $d['title'] }}" loading="lazy" width="120" height="120"></a>
            @endforeach
        </div>
    @endif
</section>

<section class="block">
    <h2>People</h2>
    <div class="rows">
        <div>@include('app.deals.partials.party', ['p' => $d['seller'], 'label' => 'Seller', 'isMe' => $role === 'seller', 'dealId' => $d['id']])</div>
        <div>@include('app.deals.partials.party', ['p' => $d['buyer'], 'label' => 'Buyer', 'isMe' => $role === 'buyer', 'dealId' => $d['id']])</div>
    </div>
</section>

@if ($shipment)
    <section class="block">
        <h2>Shipping</h2>
        <dl class="facts">
            <dt>Courier</dt><dd>{{ $shipment['courier'] }}</dd>
            <dt>Tracking</dt><dd><a href="{{ $shipment['tracking_url'] }}" target="_blank" rel="noopener">{{ $shipment['tracking_number'] }}</a></dd>
            @if ($shipment['serial_number'])<dt>Serial / IMEI</dt><dd>{{ $shipment['serial_number'] }}</dd>@endif
            <dt>Shipped</dt><dd>{{ WebDeal::date($shipment['shipped_at']) }}</dd>
            @if ($shipment['proof_photo_url'])<dt>Proof</dt><dd><a href="{{ $shipment['proof_photo_url'] }}" target="_blank" rel="noopener">Parcel photo</a></dd>@endif
            @if ($shipment['unboxing_uploaded_at'])
                <dt>Unboxing video</dt>
                <dd>Uploaded {{ WebDeal::date($shipment['unboxing_uploaded_at']) }}@if ($shipment['unboxing_video_url']). <a href="{{ $shipment['unboxing_video_url'] }}" target="_blank" rel="noopener">Watch</a>@endif</dd>
            @endif
        </dl>
    </section>
@endif

@if ($d['seller_payout'] ?? null)
    <section class="block">
        <h2>Payout to the seller</h2>
        <p>{{ $d['seller_payout']['status'] === 'paid'
            ? 'Paid to the seller\'s bank on '.WebDeal::date($d['seller_payout']['paid_at']).($d['seller_payout']['reference'] ? ', reference '.$d['seller_payout']['reference'] : '').'.'
            : 'TrustBridge is sending the money to the seller\'s bank account.' }}</p>
    </section>
@endif

{{-- ===== Ask for the other party's details (paid deals) ===== --}}
@if ($d['paid_at'] && $d['buyer'] && $d['seller'])
    <section class="block">
        <h2>The other party's details</h2>
        @foreach ($detailRequests as $r)
            @php($released = \App\Services\DetailRequestService::released($r))
            <p>Request {{ $r->stage === 1 ? '(name and phone)' : '(IC, for the police)' }}: <strong>{{ ucfirst($r->status) }}</strong>{{ $r->admin_note ? '. '.$r->admin_note : '' }}</p>
            @if ($released)
                <dl class="facts">
                    <dt>Full name</dt><dd>{{ $released['full_name'] }}</dd>
                    <dt>Phone</dt><dd>{{ $released['phone_display'] }}</dd>
                    @isset($released['ic_number'])<dt>IC number</dt><dd>{{ $released['ic_number'] }}</dd>@endisset
                    @isset($released['ic_photo_url'])<dt>IC photo</dt><dd><a href="{{ $released['ic_photo_url'] }}" target="_blank" rel="noopener">Open</a></dd>@endisset
                </dl>
            @endif
        @endforeach
        <details class="more">
            <summary>Ask the admin for their details</summary>
            <form method="POST" action="{{ route('app.deals.detail-requests', $deal) }}" enctype="multipart/form-data" class="form">
                @csrf
                <p class="muted small">First their full name (as on the IC) and phone. Their IC only with a police report. Bank details are never shared.</p>
                <fieldset class="field">
                    <legend>What do you need?</legend>
                    <div class="choice">
                        <label><input type="radio" name="stage" value="1" checked> Name and phone</label>
                        <label><input type="radio" name="stage" value="2"> IC (police report needed)</label>
                    </div>
                </fieldset>
                <div class="field">
                    <label for="dr-reason">Why?</label>
                    <textarea id="dr-reason" name="reason" required maxlength="1000"></textarea>
                </div>
                <div class="field">
                    <label for="dr-number">Police report number (IC only)</label>
                    <input id="dr-number" name="police_report_number" maxlength="60">
                </div>
                <div class="field">
                    <label for="dr-file">Police report (IC only, photo or PDF)</label>
                    <input id="dr-file" name="police_report" type="file" accept="image/jpeg,image/png,application/pdf">
                </div>
                <div class="actions"><button type="submit" class="btn btn-quiet">Send request</button></div>
            </form>
        </details>
    </section>
@endif

{{-- ===== History and documents ===== --}}
<section class="block">
    <h2>History</h2>
    <div class="rows">
        @foreach ($d['timeline'] as $e)
            <div>
                <div>
                    <div class="row-title">{{ $e['note'] ?: WebDeal::status($e['to_status']) }}</div>
                    <div class="row-sub">{{ $e['actor'] }}{{ $e['from_status'] && $e['from_status'] !== $e['to_status'] ? ', '.WebDeal::status($e['from_status']).' to '.WebDeal::status($e['to_status']) : '' }}</div>
                </div>
                <div class="row-end muted small">{{ WebDeal::date($e['at']) }}</div>
            </div>
        @endforeach
    </div>
    @if ($d['receipt_url'] || $d['report_pack_url'])
        <div class="actions gap-top">
            @if ($d['receipt_url'])<a class="btn btn-quiet btn-small" href="{{ $d['receipt_url'] }}">Download receipt (PDF)</a>@endif
            @if ($d['report_pack_url'])<a class="btn btn-quiet btn-small" href="{{ $d['report_pack_url'] }}">Police report pack (PDF)</a>@endif
        </div>
    @endif
</section>
@endsection
