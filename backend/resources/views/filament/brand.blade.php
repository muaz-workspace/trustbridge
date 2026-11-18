{{-- Logo in the top bar and on the login page: the app's shield + name (+ the staff role once logged in; colour from RoleTheme). --}}
<div class="tb-brand">
    <span class="tb-brand-mark"><x-filament::icon icon="heroicon-s-shield-check" /></span>
    <span class="tb-brand-name">TrustBridge</span>
    {{-- Role tag only after login; the login page shows just the logo + name. --}}
    @auth
        <span class="tb-brand-tag">{{ \App\Filament\Support\RoleTheme::current()['tag'] }}</span>
    @endauth
</div>
