{{--
    Small one-message pages: /join/{code} (share link) and /payment/{deal}/{result} (back from Stripe Checkout).
    They only send the user into the app; they never show deal details or change a deal.
--}}
@extends('layouts.site')

@section('title', $title.' · TrustBridge')
@section('body_class', 'page-notice')

@section('content')
    <section class="notice">
        <div class="container">
            <div class="notice-box">
                <h1>{{ $title }}</h1>
                <p class="lead">{{ $message }}</p>
                <div class="actions">
                    <a class="btn" href="{{ $appLink }}">{{ $buttonText ?? 'Back to TrustBridge' }}</a>
                </div>
                @isset($code)
                    <p class="notice-code num" aria-label="Deal code {{ implode(' ', str_split($code)) }}">{{ $code }}</p>
                @endisset
                @isset($hint)
                    <p class="notice-hint">{{ $hint }}</p>
                @endisset
            </div>
        </div>
    </section>
@endsection
