@extends('layouts.app')
@section('title', 'Bank account')

@section('content')
<div class="page-head">
    <div>
        <h1>Bank account</h1>
        <p>When you sell and the buyer confirms, TrustBridge sends the money here.</p>
    </div>
</div>

@if ($user->hasPayoutReady())
    <section class="block">
        <h2>Saved</h2>
        <dl class="facts">
            <dt>Bank</dt><dd>{{ $user->payout_bank_name }}</dd>
            <dt>Account holder</dt><dd>{{ $user->payout_account_holder }}</dd>
            <dt>Account number</dt><dd>{{ $user->maskedPayoutAccountNumber() }}</dd>
        </dl>
    </section>
@endif

<section class="block">
    <h2>{{ $user->hasPayoutReady() ? 'Change it' : 'Add one' }}</h2>
    <form method="POST" action="{{ route('app.payout') }}" class="form">
        @csrf @method('PUT')
        <div class="field">
            <label for="bank_name">Bank</label>
            <input id="bank_name" name="bank_name" value="{{ old('bank_name') }}" placeholder="Maybank" required maxlength="100">
        </div>
        <div class="field">
            <label for="account_holder">Account holder name</label>
            <input id="account_holder" name="account_holder" value="{{ old('account_holder', $user->name) }}" required maxlength="255">
        </div>
        <div class="field">
            <label for="account_number">Account number</label>
            <input id="account_number" name="account_number" inputmode="numeric" pattern="[0-9]{6,20}" autocomplete="off" required>
            <span class="hint">Digits only. Stored encrypted; only the last 4 digits are ever shown.</span>
        </div>
        <div class="field">
            <label for="payout-password">Your password</label>
            <input id="payout-password" name="password" type="password" autocomplete="current-password" required>
            <span class="hint">Asked every time, like the fingerprint in the app.</span>
        </div>
        <div class="actions"><button type="submit" class="btn">Save bank account</button></div>
    </form>
</section>
@endsection
