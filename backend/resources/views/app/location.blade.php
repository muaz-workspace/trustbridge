@extends('layouts.app')
@section('title', 'Your location')

@section('content')
<div class="page-head">
    <div>
        <h1>Your location</h1>
        <p>The other party sees your town and state, so they know where you really are.</p>
    </div>
</div>

<section class="block">
    <h2>Now</h2>
    <dl class="facts">
        <dt>Saved area</dt>
        <dd>{{ $user->location_area ?? 'Not detected yet' }}</dd>
        <dt>Detected</dt>
        <dd>{{ $user->location_updated_at ? $user->location_updated_at->diffForHumans() : '-' }}
            @if ($user->location_area && ! $user->hasFreshLocation()) <span class="muted">(too old to create or join a deal)</span> @endif
        </dd>
    </dl>
</section>

<section class="block">
    <h2>Detect again</h2>
    <p>Your browser asks to share your location. We keep only the town and state, never the exact place.
        Creating or joining a deal needs a location from the last {{ config('trustbridge.location_max_age_minutes') / 60 }} hours.</p>

    <form method="POST" action="{{ route('app.location') }}" class="form" data-geo-form>
        @csrf
        <input type="hidden" name="latitude">
        <input type="hidden" name="longitude">
        <div class="actions">
            <button type="button" class="btn" data-geo-start>Use my location</button>
        </div>
        <p class="muted small" data-geo-status role="status"></p>
        <noscript><p class="notice notice-error">Turn on JavaScript to detect your location.</p></noscript>
    </form>
</section>
@endsection
