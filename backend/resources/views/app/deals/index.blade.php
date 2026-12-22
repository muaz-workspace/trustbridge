@extends('layouts.app')
@section('title', 'Deals')

@section('content')
<div class="page-head">
    <div><h1>Your deals</h1></div>
    @if ($user->isVerified())
        <div class="actions">
            <a class="btn" href="{{ route('app.deals.create') }}">New deal</a>
            <a class="btn btn-quiet" href="{{ route('app.join') }}">Join with a code</a>
        </div>
    @endif
</div>

<nav aria-label="Filter deals" class="tabs">
    <a href="{{ route('app.deals.index') }}" @if(! $role) aria-current="page" @endif>All</a>
    <a href="{{ route('app.deals.index', ['role' => 'buyer']) }}" @if($role === 'buyer') aria-current="page" @endif>Buying</a>
    <a href="{{ route('app.deals.index', ['role' => 'seller']) }}" @if($role === 'seller') aria-current="page" @endif>Selling</a>
</nav>

@if ($deals->isEmpty())
    <p class="empty">No deals here yet.</p>
@else
    <div class="rows">
        @foreach ($deals as $deal)
            @php($other = $deal->seller_id === $user->id ? $deal->buyer : $deal->seller)
            <a href="{{ route('app.deals.show', $deal) }}">
                <div>
                    <div class="row-title">{{ $deal->title }}</div>
                    <div class="row-sub">
                        {{ $deal->seller_id === $user->id ? 'Selling' : 'Buying' }}{{ $other ? ' with '.$other->name : '' }}, code {{ $deal->code }}, {{ $deal->created_at->diffForHumans() }}
                    </div>
                </div>
                <div class="row-end">
                    <div>@include('app.partials.money', ['amount' => $deal->price])</div>
                    @include('app.partials.status', ['status' => $deal->status])
                </div>
            </a>
        @endforeach
    </div>
    @if ($deals->hasPages())
        <nav class="actions gap-top" aria-label="Pages">
            @if ($deals->previousPageUrl())<a class="btn btn-quiet btn-small" href="{{ $deals->previousPageUrl() }}">Newer</a>@endif
            <span class="muted small">Page {{ $deals->currentPage() }} of {{ $deals->lastPage() }}</span>
            @if ($deals->nextPageUrl())<a class="btn btn-quiet btn-small" href="{{ $deals->nextPageUrl() }}">Older</a>@endif
        </nav>
    @endif
@endif
@endsection
