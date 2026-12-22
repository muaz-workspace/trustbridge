@extends('layouts.app')
@section('title', 'Sign in')

@section('content')
<div class="auth">
    <h1>Sign in</h1>
    <p class="lead">Use the same account as the TrustBridge app. Staff accounts open the admin panel.</p>

    <form method="POST" action="{{ route('app.login') }}" class="form">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required autofocus @error('email') aria-invalid="true" @enderror>
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <div class="choice">
            <label><input type="checkbox" name="remember" value="1"> Keep me signed in on this browser</label>
        </div>
        <div class="actions">
            <button type="submit" class="btn">Sign in</button>
            <a href="{{ route('app.password.forgot') }}">Forgot password?</a>
        </div>
    </form>

    @include('app.auth.google')

    <p class="auth-foot">New to TrustBridge? <a href="{{ route('app.register') }}">Create an account</a></p>
</div>
@endsection
