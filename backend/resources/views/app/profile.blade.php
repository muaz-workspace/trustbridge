@extends('layouts.app')
@section('title', 'Profile')

@section('content')
<div class="page-head">
    <div>
        <h1>{{ $user->name }}</h1>
        <p>{{ $user->email }}</p>
    </div>
    @if ($user->avatarUrl())
        <img src="{{ $user->avatarUrl() }}" alt="Your profile photo" width="64" height="64" class="avatar">
    @endif
</div>

<section class="block">
    <h2>Account</h2>
    <div class="rows">
        <a href="{{ route('app.verification') }}">
            <div><div class="row-title">Verification</div><div class="row-sub">IC and face video, done in the app</div></div>
            <div class="row-end">@include('app.partials.status', ['status' => $user->isVerified() ? 'COMPLETED' : 'PENDING_ACCEPTANCE'])</div>
        </a>
        <a href="{{ route('app.location') }}">
            <div><div class="row-title">Location</div><div class="row-sub">{{ $user->location_area ?? 'Not detected yet' }}</div></div>
            <div class="row-end muted small">{{ $user->location_updated_at?->diffForHumans() }}</div>
        </a>
        @if ($user->isVerified())
            <a href="{{ route('app.payout') }}">
                <div><div class="row-title">Bank account</div><div class="row-sub">Where TrustBridge sends your money when you sell</div></div>
                <div class="row-end muted small">{{ $user->hasPayoutReady() ? $user->payout_bank_name.' '.$user->maskedPayoutAccountNumber() : 'Not added' }}</div>
            </a>
        @endif
    </div>
</section>

<section class="block">
    <h2>Details</h2>
    <form method="POST" action="{{ route('app.profile') }}" class="form">
        @csrf @method('PUT')
        <div class="field">
            <label for="name">Full name</label>
            <input id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="255" @if($user->isVerified()) readonly aria-describedby="name-hint" @endif>
            @if ($user->isVerified())<span class="hint" id="name-hint">Locked: it was checked against your IC.</span>@endif
        </div>
        <div class="field">
            <label for="phone">Mobile number</label>
            <div class="prefix"><span>+60</span><input id="phone" name="phone" type="tel" value="{{ old('phone', ltrim(substr((string) $user->phone, 3), '')) }}" required></div>
        </div>
        <div class="actions"><button type="submit" class="btn btn-quiet">Save details</button></div>
    </form>
</section>

<section class="block">
    <h2>Profile photo</h2>
    <form method="POST" action="{{ route('app.profile.avatar') }}" enctype="multipart/form-data" class="form">
        @csrf
        <div class="field">
            <label for="avatar">Photo (jpg or png)</label>
            <input id="avatar" name="avatar" type="file" accept="image/jpeg,image/png" required>
        </div>
        <div class="actions">
            <button type="submit" class="btn btn-quiet">Upload photo</button>
        </div>
    </form>
    @if ($user->avatar_path)
        <form method="POST" action="{{ route('app.profile.avatar') }}" class="gap-top">
            @csrf @method('DELETE')
            <button type="submit" class="link-button">Remove photo</button>
        </form>
    @endif
</section>

<section class="block">
    <h2>Password</h2>
    <form method="POST" action="{{ route('app.profile.password') }}" class="form">
        @csrf @method('PUT')
        <div class="field">
            <label for="current_password">Current password</label>
            <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
        </div>
        <div class="field">
            <label for="new_password">New password</label>
            <input id="new_password" name="password" type="password" autocomplete="new-password" minlength="8" required>
        </div>
        <div class="field">
            <label for="new_password_confirmation">New password again</label>
            <input id="new_password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        </div>
        <p class="muted small">The app on your phones is signed out when you change it.</p>
        <div class="actions"><button type="submit" class="btn btn-quiet">Change password</button></div>
    </form>
</section>
@endsection
