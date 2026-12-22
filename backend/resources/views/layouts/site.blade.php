{{--
    Public website layout (home page, /join/{code}, /payment/... return pages).
    Plain CSS in public/site (tokens.css = colours and sizes, base.css = shared rules, site.css = this site), no npm build.
    Same font as the app and the admin panel: IBM Plex Sans.
--}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'TrustBridge')</title>
    <meta name="description" content="@yield('description', 'Escrow for buying and selling cameras, laptops and watches between people in Malaysia.')">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:site_name" content="TrustBridge">
    <meta property="og:title" content="@yield('title', 'TrustBridge')">
    <meta property="og:description" content="@yield('description', 'Escrow for buying and selling cameras, laptops and watches between people in Malaysia.')">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <link rel="icon" href="/favicon.ico?v=2" sizes="32x32">
    <link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=ibm-plex-sans:400,500,600|ibm-plex-mono:500&display=swap">
    <link rel="stylesheet" href="/site/site.css?v=2">
</head>
<body class="@yield('body_class')">
    <a class="skip" href="#main">Skip to content</a>

    <header class="nav">
        <div class="container nav-row">
            <a class="wordmark" href="{{ url('/') }}" aria-label="TrustBridge home">
                @include('partials.wordmark-mark')
                <span>TrustBridge</span>
            </a>
            @hasSection('nav_links')
                <nav aria-label="Main">
                    <ul class="nav-links">@yield('nav_links')</ul>
                </nav>
            @endif
        </div>
    </header>

    <main id="main">
        @yield('content')
    </main>

    <footer class="footer">
        <div class="container footer-grid">
            <div class="footer-brand">
                <a class="wordmark" href="{{ url('/') }}">
                    @include('partials.wordmark-mark')
                    <span>TrustBridge</span>
                </a>
            </div>
            <nav aria-label="Footer" class="footer-links">
                <a href="{{ url('/') }}#how">How the money moves</a>
                <a href="{{ url('/') }}#faq">Questions</a>
                <a href="{{ route('app.login') }}">Sign in</a>
            </nav>
        </div>
    </footer>
</body>
</html>
