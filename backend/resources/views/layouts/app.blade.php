{{--
    Web app layout (/app/...): buyers and sellers using TrustBridge in a browser.
    Same look as the public website (public/site/site.css) plus public/site/app.css. Plain pages: a heading on a navy rule,
    content on hairlines, no cards. Plain JS in public/site/app.js (location, camera recorder, chat refresh).
--}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'TrustBridge') · TrustBridge</title>
    <link rel="icon" href="/favicon.ico?v=2" sizes="32x32">
    <link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=ibm-plex-sans:400,500,600|ibm-plex-mono:500&display=swap">
    <link rel="stylesheet" href="/site/site.css?v=2">
    <link rel="stylesheet" href="/site/app.css?v=5">
    <script src="/site/app.js?v=3" defer></script>
</head>
<body class="webapp">
    <a class="skip" href="#main">Skip to content</a>

    <header class="nav">
        <div class="container app-container nav-row">
            <a class="wordmark" href="{{ auth()->check() ? route('app.home') : url('/') }}" aria-label="TrustBridge home">
                @include('partials.wordmark-mark')
                <span>TrustBridge</span>
            </a>
            @auth
                @php($unread = auth()->user()->inboxMessages()->whereNull('read_at')->count())
                <nav aria-label="Main" class="app-nav">
                    <ul class="nav-links">
                        <li><a href="{{ route('app.home') }}" @if(request()->routeIs('app.home')) aria-current="page" @endif>Home</a></li>
                        <li><a href="{{ route('app.deals.index') }}" @if(request()->routeIs('app.deals.*', 'app.join*')) aria-current="page" @endif>Deals</a></li>
                        <li><a href="{{ route('app.notifications') }}" @if(request()->routeIs('app.notifications')) aria-current="page" @endif>Notifications @if ($unread)<span class="count" aria-label="{{ $unread }} unread">{{ $unread }}</span>@endif</a></li>
                        <li><a href="{{ route('app.profile') }}" @if(request()->routeIs('app.profile', 'app.payout', 'app.verification', 'app.location')) aria-current="page" @endif>Profile</a></li>
                        <li>
                            <form method="POST" action="{{ route('app.logout') }}">
                                @csrf
                                <button type="submit" class="nav-signout">Sign out</button>
                            </form>
                        </li>
                    </ul>
                </nav>
            @endauth
        </div>
    </header>

    <main id="main" class="container app-container app-main">
        @if (session('success'))
            <p class="notice notice-ok" role="status">{{ session('success') }}</p>
        @endif
        @if (session('error'))
            <p class="notice notice-error" role="alert">{{ session('error') }}</p>
        @endif
        @if ($errors->any())
            <div class="notice notice-error" role="alert">
                <p>Please check the form:</p>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="app-footer">
        <div class="container app-container app-footer-row">
            <p>TrustBridge · Stripe test mode, no real money moves.</p>
        </div>
    </footer>
</body>
</html>
