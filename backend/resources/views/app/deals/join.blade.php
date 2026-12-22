@extends('layouts.app')
@section('title', 'Join a deal')

@section('content')
<div class="auth">
    <h1>Join a deal</h1>
    <p class="lead">Type the 6-character code the other party sent you.</p>
    <form method="GET" action="{{ route('app.join') }}" class="form">
        <div class="field">
            <label for="code">Code</label>
            <input id="code" name="code" class="code" maxlength="6" minlength="6" pattern="[A-Za-z0-9]{6}" autocapitalize="characters" autocomplete="off" required autofocus>
        </div>
        <div class="actions"><button type="submit" class="btn">Find deal</button></div>
    </form>
</div>
@endsection
