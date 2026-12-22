@extends('layouts.app')
@section('title', 'Set a new password')

@section('content')
<div class="auth">
    <h1>Set a new password</h1>
    <p class="lead">Type the 6-digit code from the email.</p>

    <form method="POST" action="{{ route('app.password.reset') }}" class="form">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email', $email) }}" required>
        </div>
        <div class="field">
            <label for="code">Code</label>
            <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
        </div>
        <div class="field">
            <label for="password">New password</label>
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
        </div>
        <div class="field">
            <label for="password_confirmation">New password again</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        </div>
        <div class="actions"><button type="submit" class="btn">Change password</button></div>
    </form>

    <p class="auth-foot"><a href="{{ route('app.password.forgot') }}">Send a new code</a></p>
</div>
@endsection
