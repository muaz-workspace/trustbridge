@extends('layouts.app')
@section('title', 'New deal')

@section('content')
<div class="page-head">
    <div>
        <h1>New deal</h1>
        <p>You get a 6-character code to send to the other party.</p>
    </div>
</div>

@if (! $user->hasPayoutReady())
    <p class="notice">To be the seller you need a bank account saved first. <a href="{{ route('app.payout') }}">Add bank account</a></p>
@endif

<form method="POST" action="{{ route('app.deals.store') }}" enctype="multipart/form-data" class="form">
    @csrf
    <fieldset class="field">
        <legend>I am the</legend>
        <div class="choice">
            <label><input type="radio" name="role" value="seller" @checked(old('role', 'seller') === 'seller') required> Seller</label>
            <label><input type="radio" name="role" value="buyer" @checked(old('role') === 'buyer')> Buyer</label>
        </div>
    </fieldset>
    <div class="field">
        <label for="title">Item</label>
        <input id="title" name="title" value="{{ old('title') }}" placeholder="Sony A7 III body" required maxlength="120">
    </div>
    <div class="field-row">
        <div class="field">
            <label for="category">Category</label>
            <select id="category" name="category" required>
                @foreach (\App\Support\DealRules::CATEGORIES as $c)<option value="{{ $c }}" @selected(old('category') === $c)>{{ ucfirst($c) }}</option>@endforeach
            </select>
        </div>
        <div class="field">
            <label for="item_condition">Condition</label>
            <select id="item_condition" name="item_condition" required>
                @foreach (\App\Support\DealRules::CONDITIONS as $c)<option value="{{ $c }}" @selected(old('item_condition') === $c)>{{ ucfirst(str_replace('_', ' ', $c)) }}</option>@endforeach
            </select>
        </div>
    </div>
    <div class="field-row">
        <div class="field">
            <label for="price">Price (RM)</label>
            <input id="price" name="price" type="number" inputmode="decimal" step="0.01" min="2" max="100000" value="{{ old('price') }}" required>
            <span class="hint">From RM 2.00 to RM 100,000.00.</span>
        </div>
        <div class="field">
            <label for="inspection_days">Days the buyer has to check it</label>
            <input id="inspection_days" name="inspection_days" type="number" min="1" max="14" value="{{ old('inspection_days', 3) }}" required>
            <span class="hint">1 to 14 days after shipping.</span>
        </div>
    </div>
    <div class="field">
        <label for="description">Description (optional)</label>
        <textarea id="description" name="description" maxlength="2000">{{ old('description') }}</textarea>
    </div>
    <div class="field">
        <label for="photos">Photos (up to 5, optional)</label>
        <input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png" multiple>
    </div>
    <div class="actions"><button type="submit" class="btn">Create deal</button></div>
</form>
@endsection
