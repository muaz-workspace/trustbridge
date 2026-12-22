{{--
    Left half of the staff sign-in page (AdminPanelProvider: SIMPLE_LAYOUT_START, guests only).
    On narrow screens it shrinks to a navy strip above the form (theme.blade.php: .tb-login-aside).
--}}
<aside class="tb-login-aside" aria-label="TrustBridge staff">
    <div class="tb-login-brand">
        @include('partials.wordmark-mark')
        <span>TrustBridge</span>
    </div>
    <div class="tb-login-copy">
        <p class="tb-login-title">Staff sign in</p>
        <p class="tb-login-text">Verifications, disputes and seller payouts. Every IC view and every money decision is recorded.</p>
    </div>
    <p class="tb-login-foot">Stripe test mode. No real money moves.</p>
</aside>
