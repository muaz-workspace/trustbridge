{{--
    Public home page ("/"). Explains the escrow in plain words and offers the demo APK.
    Day counts come from config/trustbridge.php, so the page never disagrees with the server.
    $apk = ['size' => '38 MB'] when storage/app/private/apk/TrustBridge-demo.apk exists, else null (button hidden).
--}}
@extends('layouts.site')

@section('title', 'TrustBridge: escrow for buying from strangers in Malaysia')

@section('nav_links')
    <li><a href="#how">How it works</a></li>
    <li><a href="#faq">Questions</a></li>
    <li><a href="{{ route('app.login') }}">Sign in</a></li>
    @if ($apk)
        <li><a class="btn btn-small" href="{{ route('apk.download') }}">Download</a></li>
    @endif
@endsection

@section('content')
    {{-- 1. Hero: the promise, the action, and one deal with its money held --}}
    <section class="hero">
        <div class="container hero-grid">
            <div class="hero-text">
                <h1>Pay a stranger. Keep your money safe.</h1>
                <p class="lead">Stripe holds your payment until the item is in your hands.</p>
                <div class="actions">
                    @auth
                        <a class="btn" href="{{ route('app.home') }}">Open TrustBridge</a>
                    @else
                        <a class="btn" href="{{ route('app.login') }}">Sign in</a>
                        <a class="btn btn-quiet" href="{{ route('app.register') }}">Create an account</a>
                    @endauth
                </div>
                @if ($apk)
                    <p class="hero-apk">Or use the phone app: <a href="{{ route('apk.download') }}">download for Android</a> ({{ $apk['size'] }}).</p>
                @endif
            </div>

            <figure class="deal" aria-label="Example deal">
                <div class="deal-head">
                    <span class="deal-code num">Deal K7Q2MX</span>
                    <span class="pill pill-held">Held by Stripe</span>
                </div>
                <p class="deal-item">Fujifilm X-T5 body, used, with box</p>
                <p class="deal-price num"><span class="rm">RM</span>5,350.00</p>
                <ol class="deal-path">
                    <li class="done">Paid by buyer</li>
                    <li class="now">Held by Stripe</li>
                    <li>Shipped</li>
                    <li>Checked by buyer</li>
                    <li>Paid to seller</li>
                </ol>
                <figcaption>Example deal. The seller has {{ $dispatchDays }} days to ship.</figcaption>
            </figure>
        </div>
    </section>

    {{-- 2. How the money moves: the real escrow path, one named moment per row --}}
    <section class="section" id="how">
        <div class="container split">
            <div class="split-text">
                <h2>How the money moves</h2>
                <ol class="steps">
                    <li>
                        <h3>You agree on a deal</h3>
                        <p>One of you creates it, the other joins with a 6-character code.</p>
                    </li>
                    <li class="steps-held">
                        <h3>The buyer pays, Stripe holds it</h3>
                        <p>The seller sees the money is there, but cannot touch it.</p>
                    </li>
                    <li>
                        <h3>The seller ships</h3>
                        <p>With a tracking number within {{ $dispatchDays }} days, or the buyer is refunded.</p>
                    </li>
                    <li>
                        <h3>The buyer films the unboxing</h3>
                        <p>Then confirms or reports a problem within the inspection period (1 to 14 days).</p>
                    </li>
                    <li>
                        <h3>The seller is paid</h3>
                        <p>By bank transfer, recorded with its reference.</p>
                    </li>
                </ol>
            </div>
            <figure class="screen" data-slot="deal-detail" data-alt="The TrustBridge app showing a deal with the money held by Stripe">
                <img src="/site/img/deal-detail.webp" width="616" height="1300" loading="lazy" alt="The TrustBridge app showing a deal with the money held by Stripe">
            </figure>
        </div>
    </section>

    {{-- 3. When something goes wrong: what an admin can decide --}}
    <section class="section section-band">
        <div class="container">
            <h2>If the item is not as described</h2>
            <p class="lead">The money stays held while an admin reads both sides and watches the unboxing video. Then they decide.</p>
            <dl class="outcomes">
                <div>
                    <dt>Refund</dt>
                    <dd>The buyer gets the full amount back through Stripe.</dd>
                </div>
                <div>
                    <dt>Refund after return</dt>
                    <dd>The buyer sends it back within {{ $returnDays }} days; the seller has {{ $returnCheckDays }} days to check it.</dd>
                </div>
                <div>
                    <dt>Release</dt>
                    <dd>The item was fine. The seller is paid.</dd>
                </div>
            </dl>
        </div>
    </section>

    {{-- 4. Who can trade --}}
    <section class="section">
        <div class="container split split-flip">
            <figure class="screen" data-slot="verify" data-alt="The identity check screen in the TrustBridge app">
                <img src="/site/img/verify.webp" width="616" height="1300" loading="lazy" alt="The identity check screen in the TrustBridge app">
            </figure>
            <div class="split-text">
                <h2>Everyone is checked first</h2>
                <ul class="checks">
                    <li><strong>MyKad and a 15-second face video</strong>, checked by a person.</li>
                    <li><strong>A bank account</strong> before anyone can sell.</li>
                    <li><strong>Your district from GPS</strong>, never your exact location.</li>
                </ul>
            </div>
        </div>
    </section>

    {{-- 5. Questions --}}
    <section class="section section-tight" id="faq">
        <div class="container faq">
            <h2>Questions</h2>
            <div class="faq-list">
                <details>
                    <summary>Who is holding my money?</summary>
                    <p>Stripe. TrustBridge never sees your card number.</p>
                </details>
                <details>
                    <summary>What if the seller never ships?</summary>
                    <p>After {{ $dispatchDays }} days without a tracking number, you are refunded automatically.</p>
                </details>
                <details>
                    <summary>What if I forget to confirm?</summary>
                    <p>When the inspection period ends with no problem reported, the seller is paid.</p>
                </details>
                <details>
                    <summary>Does it cost anything?</summary>
                    <p>No. It runs in Stripe test mode, so only test cards work.</p>
                </details>
                <details>
                    <summary>Is there an iPhone app?</summary>
                    <p>Not yet. TrustBridge runs on Android 8.0 and newer.</p>
                </details>
            </div>
        </div>
    </section>

    {{-- 6. Close: the download beside one last screen --}}
    <section class="close" id="download">
        <div class="container split">
            <div class="split-text">
                <h2>Try it with a test card</h2>
                @if ($apk)
                    <p class="lead">Install the demo app, verify with dummy details and run a deal end to end.</p>
                    <div class="actions">
                        <a class="btn btn-on-band" href="{{ route('apk.download') }}">Download APK</a>
                        <span class="close-meta num">Android 8.0+, {{ $apk['size'] }}</span>
                    </div>
                @else
                    <p class="lead">Sign in in your browser, then run a deal end to end with a Stripe test card.</p>
                    <div class="actions">
                        <a class="btn btn-on-band" href="{{ route('app.login') }}">Sign in</a>
                    </div>
                @endif
            </div>
            <figure class="screen screen-on-band" data-slot="create-deal" data-alt="Creating a deal in the TrustBridge app">
                <img src="/site/img/create-deal.webp" width="616" height="1300" loading="lazy" alt="Creating a deal in the TrustBridge app">
            </figure>
        </div>
    </section>
@endsection
