{{-- Add phone: a new "Continue with Google" account has no phone number (Google gives none). Same step as the app's Add phone screen. --}}
@extends('layouts.app')
@section('title', 'Add your phone number')

@section('content')
<div class="auth">
    <h1>Add your phone number</h1>
    <p class="lead">Google does not share your phone number. TrustBridge needs one for every account.</p>

    <form method="POST" action="{{ route('app.phone') }}" class="form">
        @csrf
        @method('PUT')
        <div class="field">
            <label for="phone">Mobile number</label>
            <div class="prefix"><span>+60</span><input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="12-345 6789" value="{{ old('phone') }}" required autofocus @error('phone') aria-invalid="true" @enderror></div>
        </div>
        <div class="actions">
            <button type="submit" class="btn">Save phone number</button>
        </div>
    </form>

    <form method="POST" action="{{ route('app.logout') }}" class="auth-foot">
        @csrf
        <button type="submit" class="link-button">Sign out</button>
    </form>
</div>
@endsection
