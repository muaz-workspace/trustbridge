@extends('layouts.app')
@section('title', 'Create an account')

@section('content')
<div class="auth">
    <h1>Create an account</h1>
    <p class="lead">Use the name on your MyKad: it is checked when you verify in the app.</p>

    <form method="POST" action="{{ route('app.register') }}" class="form">
        @csrf
        <div class="field">
            <label for="name">Full name</label>
            <input id="name" name="name" autocomplete="name" value="{{ old('name') }}" required maxlength="255">
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required>
        </div>
        <div class="field">
            <label for="phone">Mobile number</label>
            <div class="prefix"><span>+60</span><input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel-national" placeholder="12-345 6789" value="{{ old('phone') }}" required></div>
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
            <span class="hint">At least 8 characters.</span>
        </div>
        <div class="field">
            <label for="password_confirmation">Password again</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        </div>
        <div class="actions"><button type="submit" class="btn">Create account</button></div>
    </form>

    @include('app.auth.google')

    <p class="auth-foot">Already have an account? <a href="{{ route('app.login') }}">Sign in</a></p>
</div>
@endsection
