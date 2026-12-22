{{-- Logo in the top bar and on the login page: the shared TrustBridge mark + name (+ the staff role once logged in; colour from RoleTheme). --}}
<div class="tb-brand">
    @include('partials.wordmark-mark')
    <span class="tb-brand-name">TrustBridge</span>
    {{-- Role tag only after login; the login page shows just the logo + name. --}}
    @auth
        <span class="tb-brand-tag">{{ \App\Filament\Support\RoleTheme::current()['tag'] }}</span>
    @endauth
</div>
