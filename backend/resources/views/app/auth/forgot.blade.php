@extends('layouts.app')
@section('title', 'Forgot password')

@section('content')
<div class="auth">
    <h1>Forgot password</h1>
    <p class="lead">We email you a 6-digit code to set a new password.</p>

    <form method="POST" action="{{ route('app.password.forgot') }}" class="form">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required autofocus>
        </div>
        <div class="actions"><button type="submit" class="btn">Send code</button></div>
    </form>

    <p class="auth-foot"><a href="{{ route('app.login') }}">Back to sign in</a></p>
</div>
@endsection
