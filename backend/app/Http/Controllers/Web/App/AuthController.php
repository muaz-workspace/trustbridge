<?php

namespace App\Http\Controllers\Web\App;

use App\Contracts\GoogleTokenVerifier;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Services\Auth\GoogleAccounts;
use App\Services\PasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Web app sign in, register, forgot password and sign out.
 *
 * The app uses Sanctum tokens; the browser uses a normal Laravel session (the "web" guard).
 * The rules are the same: register uses RegisterRequest (shared with the API) and the password reset
 * goes through PasswordResetService (6-digit code by email).
 */
class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('app.auth.login');
    }

    /**
     * POST /app/login - ONE sign in page for everyone. Same answer for "no such email" and "wrong password".
     * Buyers and sellers go to the web app; staff go straight to the admin panel (/admin), where Filament and the
     * Gates still decide what their role (Admin, Reviewer, Finance) may see.
     */
    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'The email or password is wrong.']);
        }

        return $this->signIn($request, $user, $request->boolean('remember'));
    }

    /**
     * POST /app/auth/google - "Continue with Google". Google's button (Google Identity Services) gives the page an ID
     * token, which the page posts here with the normal CSRF token. The server checks the token exactly like the app's
     * POST /api/auth/google (signature, expiry, issuer, audience = GOOGLE_CLIENT_ID) and uses the same GoogleAccounts.
     */
    public function google(Request $request, GoogleTokenVerifier $verifier, GoogleAccounts $accounts): RedirectResponse
    {
        $request->validate(['credential' => ['required', 'string', 'max:4096']]);

        if (! config('services.google.client_id')) {
            return redirect()->route('app.login')->with('error', 'Sign in with Google is not set up on this server yet.');
        }
        $google = $verifier->verify($request->input('credential'));
        if (! $google) {
            return redirect()->route('app.login')->with('error', 'Google sign-in failed. Please try again.');
        }
        if (! $google->emailVerified) {
            return redirect()->route('app.login')->with('error', 'Your Google account email is not verified yet.');
        }

        [$user] = $accounts->findOrCreate($google);

        return $this->signIn($request, $user, remember: false);
    }

    /** Both sign in ways end here. A new Google account has no phone yet: 'web.user' sends it to the Add phone page. */
    private function signIn(Request $request, User $user, bool $remember): RedirectResponse
    {
        // Suspended users CAN still sign in to see their deals; create / join / pay are blocked by 'not.suspended'.
        Auth::login($user, $remember);
        $request->session()->regenerate(); // new session id after login (stops session fixation)

        if ($user->isAdmin()) {
            return redirect()->intended('/admin'); // the admin page they asked for, else the dashboard
        }
        if (str_starts_with((string) session('url.intended'), url('/admin'))) {
            session()->forget('url.intended'); // a user who first tried /admin goes to the web app, not a 403
        }

        return redirect()->intended(route('app.home'));
    }

    public function showRegister(): View
    {
        return view('app.auth.register');
    }

    public function register(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // role / verification_status / account_status use the DB defaults (user, unverified, active).
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'], // hashed by the model cast
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('app.location')->with('success', 'Account created. Next: share your location.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('app.login')->with('success', 'You are signed out.');
    }

    public function showForgot(): View
    {
        return view('app.auth.forgot');
    }

    /** POST /app/forgot-password - emails a 6-digit code. Same answer for every email. */
    public function forgot(Request $request, PasswordResetService $resets): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $resets->sendCode($data['email']);

        return redirect()->route('app.password.reset', ['email' => $data['email']])
            ->with('success', 'If this email has a TrustBridge account, we have sent a 6-digit code to it. It works for '
                .PasswordResetService::EXPIRES_MINUTES.' minutes.');
    }

    public function showReset(Request $request): View
    {
        return view('app.auth.reset', ['email' => (string) $request->query('email', '')]);
    }

    public function reset(Request $request, PasswordResetService $resets): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)], // same rule as register
        ]);

        $resets->reset($data['email'], $data['code'], $data['password']);

        return redirect()->route('app.login')->with('success', 'Password changed. Sign in with your new password.');
    }
}
