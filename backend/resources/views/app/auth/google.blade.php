{{--
    "Continue with Google" (Google Identity Services). Shown only when GOOGLE_CLIENT_ID is set.
    Google's button gives the page an ID token; public/site/app.js puts it in this form and posts it with the CSRF token
    to POST /app/auth/google, where the server checks it (Web\App\AuthController::google).
    The web client ID must list this site under "Authorised JavaScript origins" in Google Cloud, or the button shows an error.
--}}
@if (config('services.google.client_id'))
    <div class="google-signin">
        <p class="google-or">or</p>
        <script src="https://accounts.google.com/gsi/client" async></script>
        <div id="g_id_onload"
             data-client_id="{{ config('services.google.client_id') }}"
             data-callback="trustbridgeGoogleCredential"
             data-ux_mode="popup"
             data-auto_prompt="false"></div>
        <div class="g_id_signin" data-type="standard" data-theme="outline" data-size="large" data-shape="rectangular"
             data-text="continue_with" data-logo_alignment="left" data-width="320"></div>
        <form method="POST" action="{{ route('app.google') }}" data-google-form>
            @csrf
            <input type="hidden" name="credential">
        </form>
    </div>
@endif
