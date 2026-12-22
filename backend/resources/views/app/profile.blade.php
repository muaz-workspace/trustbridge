@extends('layouts.app')
@section('title', 'Profile')

@section('content')
<div class="profile-head">
    {{-- The photo itself is the button: click it, pick a picture, and it uploads at once (app.js section 5). --}}
    <form method="POST" action="{{ route('app.profile.avatar') }}" enctype="multipart/form-data" class="avatar-form" data-avatar-form>
        @csrf
        <input id="avatar" name="avatar" type="file" accept="image/jpeg,image/png" required class="avatar-input visually-hidden">
        <label for="avatar" class="avatar-pick" title="{{ $user->avatarUrl() ? 'Change profile photo' : 'Add a profile photo' }}">
            @if ($user->avatarUrl())
                <img src="{{ $user->avatarUrl() }}" alt="" width="88" height="88" class="avatar avatar-lg">
            @else
                <span class="avatar avatar-lg avatar-empty" aria-hidden="true">{{ collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') }}</span>
            @endif
            <span class="avatar-badge" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M9 3 7.2 5H4a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-3.2L15 3H9Zm3 5a5 5 0 1 1 0 10 5 5 0 0 1 0-10Zm0 2a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z"/></svg>
            </span>
            <span class="visually-hidden">{{ $user->avatarUrl() ? 'Change profile photo' : 'Add a profile photo' }}</span>
        </label>
        <span class="avatar-status small muted" data-avatar-status aria-live="polite"></span>
        <button type="submit" class="btn btn-quiet avatar-upload" data-avatar-submit>Upload photo</button>
    </form>
    <div class="profile-id">
        <h1>{{ $user->name }}</h1>
        <p>{{ $user->email }}</p>
        @if ($user->avatar_path)
            <form method="POST" action="{{ route('app.profile.avatar') }}">
                @csrf @method('DELETE')
                <button type="submit" class="link-button small">Remove photo</button>
            </form>
        @endif
    </div>
</div>

<section class="block">
    <h2>Account</h2>
    <div class="rows">
        <a href="{{ route('app.verification') }}">
            <div><div class="row-title">Verification</div><div class="row-sub">IC and face video, done in the app</div></div>
            <div class="row-end">@include('app.partials.verification-status')</div>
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
