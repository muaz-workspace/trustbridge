@extends('layouts.app')
@section('title', $d['title'])

@section('content')
<div class="page-head">
    <div>
        <p class="muted small">Deal {{ $d['code'] }}</p>
        <h1>{{ $d['title'] }}</h1>
    </div>
    <div class="row-end deal-price-small">@include('app.partials.money', ['amount' => $d['price']])</div>
</div>

@if ($d['my_role'])
    <p class="notice">You are already in this deal. <a href="{{ route('app.deals.show', $d['id']) }}">Open it</a></p>
@endif

<section class="block">
    <h2>Item</h2>
    <dl class="facts">
        <dt>Category</dt><dd>{{ ucfirst($d['category']) }}</dd>
        <dt>Condition</dt><dd>{{ ucfirst(str_replace('_', ' ', $d['item_condition'])) }}</dd>
        <dt>Buyer checks it for</dt><dd>{{ $d['inspection_days'] }} days after shipping</dd>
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
        <div>@include('app.deals.partials.party', ['p' => $d['seller'], 'label' => 'Seller', 'isMe' => false, 'dealId' => $d['id']])</div>
        <div>@include('app.deals.partials.party', ['p' => $d['buyer'], 'label' => 'Buyer', 'isMe' => false, 'dealId' => $d['id']])</div>
    </div>
</section>

@if (! $d['my_role'] && $d['open_role'])
    <section class="block">
        <h2>Join as the {{ $d['open_role'] }}</h2>
        @if ($d['open_role'] === 'seller' && ! $user->hasPayoutReady())
            <p>You need a bank account saved before you can be the seller. <a href="{{ route('app.payout') }}">Add bank account</a></p>
        @else
            <form method="POST" action="{{ route('app.deals.accept', $d['id']) }}" class="form">
                @csrf
                <p>{{ $d['open_role'] === 'buyer' ? 'Next you pay, and Stripe holds the money until you confirm the item is OK.' : 'Next the buyer pays, then you ship.' }}</p>
                <div class="actions"><button type="submit" class="btn">Join deal</button> <a href="{{ route('app.home') }}">Not now</a></div>
            </form>
        @endif
    </section>
@endif
@endsection
