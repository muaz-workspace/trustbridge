<?php

namespace App\Http\Controllers\Api;

use App\Contracts\GoogleTokenVerifier;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Register, login, logout and "who am I" for the Android app.
 *
 * Login returns a Sanctum token. The app sends it on every request as:
 *   Authorization: Bearer <token>
 */
class AuthController extends Controller
{
    /** POST /api/register */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', new \App\Rules\MalaysianMobile], // e.g. 012-345 6789 or +60 12-345 6789; saved as +60123456789
            'password' => ['required', 'confirmed', Password::min(8)],   // needs password_confirmation too
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        // role / verification_status / account_status use the DB defaults:
        // user, unverified, active. The request cannot change them.
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'], // hashed automatically by the 'hashed' cast
        ]);

        $user->refresh(); // load DB default values (verification_status etc.)

        $token = $user->createToken($data['device_name'] ?? 'android')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ], 201);
    }

    /** POST /api/login */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', $data['email'])->first();

        // Same message for "no such email" and "wrong password",
        // so nobody can use login to check which emails are registered.
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => 'The provided credentials are incorrect.',
            ]);
        }

        // Suspended users CAN still log in (to see their existing deals).
        // Creating / joining / paying is blocked by the EnsureNotSuspended middleware.
        $token = $user->createToken($data['device_name'] ?? 'android')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
        ]);
    }

    /**
     * POST /api/auth/google  { id_token, device_name? } - "Sign in with Google".
     *
     * The app gets the ID token from Google's sign-in sheet; we check it with Google (GoogleTokenVerifier), then:
     *   1. a user with this Google account id   -> log in;
     *   2. else a user with the same email      -> link the Google account to it, log in (Google confirmed the email);
     *   3. else                                  -> new account with Google's name and email, no phone yet.
     * "needs_phone": true tells the app to ask for the phone number before Home (every account needs one).
     */
    public function google(Request $request, GoogleTokenVerifier $verifier): JsonResponse
    {
        $data = $request->validate([
            'id_token' => ['required', 'string', 'max:4096'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        if (! config('services.google.client_id')) {
            return response()->json(['message' => 'Sign in with Google is not set up on this server yet.', 'code' => 'GOOGLE_NOT_CONFIGURED'], 503);
        }

        $google = $verifier->verify($data['id_token']);
        if (! $google) {
            throw ValidationException::withMessages(['id_token' => 'Google sign-in failed. Please try again.']);
        }
        if (! $google->emailVerified) {
            throw ValidationException::withMessages(['id_token' => 'Your Google account email is not verified yet.']);
        }

        $created = false;
        $user = User::where('google_id', $google->googleId)->first();
        if (! $user) {
            $user = User::where('email', $google->email)->first();
            if ($user) {
                $user->forceFill(['google_id' => $google->googleId])->save(); // link to the existing account
            } else {
                $user = new User([
                    'name' => $google->name !== '' ? $google->name : Str::before($google->email, '@'),
                    'email' => $google->email,
                    'password' => Str::random(40), // unknown to anyone; "Forgot password" can set a real one
                ]);
                $user->google_id = $google->googleId;
                $user->save();
                $user->refresh(); // DB defaults: role user, unverified, active
                $created = true;
            }
        }

        // Same as password login: suspended users may still log in to see their deals.
        $token = $user->createToken($data['device_name'] ?? 'android')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
            'needs_phone' => blank($user->phone),
        ], $created ? 201 : 200);
    }

    /** POST /api/logout - deletes only the token used for this request (this phone). */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /** GET /api/me */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }
}
