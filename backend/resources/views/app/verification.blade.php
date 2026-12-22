@extends('layouts.app')
@section('title', 'Verification')

@section('content')
<div class="page-head">
    <div>
        <h1>Verification</h1>
        <p>You must be verified to create, join or pay for a deal.</p>
    </div>
</div>

<section class="block">
    <h2>Status</h2>
    <dl class="facts">
        <dt>Your status</dt>
        <dd>
            @switch($user->verification_status)
                @case('verified') <span class="status status-done">Verified</span> @break
                @case('pending') <span class="status">Waiting for review</span> @break
                @case('rejected') <span class="status status-problem">Rejected</span> @break
                @default <span class="status">Not verified</span>
            @endswitch
        </dd>
        @if ($latest)
            <dt>Sent</dt>
            <dd>{{ $latest->created_at->timezone('Asia/Kuala_Lumpur')->format('j M Y, g:i a') }}</dd>
            @if ($latest->status === 'rejected' && $latest->reject_reason)
                <dt>Reason</dt>
                <dd>{{ $latest->reject_reason }}</dd>
            @endif
        @endif
    </dl>
</section>

@unless ($user->isVerified())
    <section class="block">
        <h2>Verify in the app</h2>
        <p>Verification needs photos of your MyKad and a 15-second face video. The TrustBridge Android app checks them on your phone
            (the IC number on the photo and that a real person is in front of the camera), so it cannot be done in a browser.</p>
        <ol class="rows">
            <li>Install the TrustBridge app and sign in with this account.</li>
            <li>Open Profile, then Verify identity.</li>
            <li>An admin reviews it, usually within a day. This page shows the result.</li>
        </ol>
        @if ($apk)
            <div class="actions gap-top">
                <a class="btn" href="{{ route('apk.download') }}">Download the app ({{ $apk['size'] }})</a>
            </div>
        @endif
    </section>
@endunless
@endsection
