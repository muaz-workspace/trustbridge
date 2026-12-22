@extends('layouts.app')
@section('title', 'Home')

@section('content')
<div class="page-head">
    <div>
        <h1>Hi, {{ \Illuminate\Support\Str::before($user->name, ' ') ?: $user->name }}</h1>
        <p>{{ $user->location_area ? $user->location_area.', detected '.$user->location_updated_at->diffForHumans() : 'Location not detected yet' }}</p>
    </div>
    <div class="actions">
        @if ($user->isVerified())
            <a class="btn" href="{{ route('app.deals.create') }}">New deal</a>
            <a class="btn btn-quiet" href="{{ route('app.join') }}">Join with a code</a>
        @endif
    </div>
</div>

@if ($user->isSuspended())
    <p class="notice notice-error">Your account is suspended. You can still see your deals, but you cannot create, join or pay.</p>
@elseif (! $user->isVerified())
    <p class="notice">You need to verify your identity before you can trade. <a href="{{ route('app.verification') }}">How to verify</a></p>
@endif
@unless ($user->hasFreshLocation())
    <p class="notice">Creating or joining a deal needs your current location. <a href="{{ route('app.location') }}">Detect my location</a></p>
@endunless

<section class="block" aria-labelledby="money-h">
    <h2 id="money-h" class="visually-hidden">Where your money is</h2>
    <dl class="figures">
        <div class="held">
            <dt>Held by Stripe for your purchases</dt>
            <dd>@include('app.partials.money', ['amount' => $summary['held_for_my_purchases']])</dd>
        </div>
        <div>
            <dt>Waiting to be paid to you</dt>
            <dd>@include('app.partials.money', ['amount' => $summary['waiting_to_be_paid_to_me']])</dd>
        </div>
        <div>
            <dt>Paid out to you</dt>
            <dd>@include('app.partials.money', ['amount' => $summary['paid_out_to_me']])</dd>
        </div>
    </dl>
</section>

<section class="block">
    <div class="block-head">
        <h2>Needs your action</h2>
        <a class="small" href="{{ route('app.deals.index') }}">All deals</a>
    </div>
    @if ($needsAction->isEmpty())
        <p class="empty">Nothing is waiting for you right now.</p>
    @else
        <div class="rows">
            @foreach ($needsAction as $d)
                <a href="{{ route('app.deals.show', $d['id']) }}">
                    <div>
                        <div class="row-title">{{ $d['title'] }}</div>
                        <div class="row-sub">{{ \App\Support\WebDeal::nextStep($d) }}</div>
                    </div>
                    <div class="row-end">
                        <div>@include('app.partials.money', ['amount' => $d['price']])</div>
                        @include('app.partials.status', ['status' => $d['status']])
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</section>
@endsection
