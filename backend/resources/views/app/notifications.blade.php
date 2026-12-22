@extends('layouts.app')
@section('title', 'Notifications')

@section('content')
<div class="page-head"><h1>Notifications</h1></div>

<section class="block">
    <div class="block-head"><h2>Latest</h2><span class="muted small">{{ $messages->count() }} shown</span></div>
    @if ($messages->isEmpty())
        <p class="empty">Nothing yet. When something happens in one of your deals, it shows here.</p>
    @else
        <div class="rows">
            @foreach ($messages as $m)
                @if ($m->deal_id)
                    <a href="{{ route('app.deals.show', $m->deal_id) }}">
                @else
                    <div>
                @endif
                    <div>
                        <div class="row-title">{{ $m->title }} @unless($m->read_at)<span class="status status-held">New</span>@endunless</div>
                        <div class="row-sub">{{ $m->body }}</div>
                    </div>
                    <div class="row-end muted small">{{ $m->created_at->diffForHumans() }}</div>
                @if ($m->deal_id) </a> @else </div> @endif
            @endforeach
        </div>
    @endif
</section>
@endsection
