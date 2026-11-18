<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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
            'phone' => ['required', 'string', 'regex:/^01[0-9]{8,9}$/'], // Malaysian mobile, e.g. 0123456789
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
