<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PasswordResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** Forgot password from the app login screen. The rules are in PasswordResetService. */
class PasswordResetController extends Controller
{
    /** POST /api/forgot-password  { email } */
    public function forgot(Request $request, PasswordResetService $resets): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $resets->sendCode($data['email']);

        // Same answer for every email, registered or not.
        return response()->json([
            'message' => 'If this email has a TrustBridge account, we have sent a 6-digit code to it.',
            'expires_minutes' => PasswordResetService::EXPIRES_MINUTES,
        ]);
    }

    /** POST /api/reset-password  { email, code, password, password_confirmation } */
    public function reset(Request $request, PasswordResetService $resets): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)], // same rule as register
        ]);

        $resets->reset($data['email'], $data['code'], $data['password']);

        return response()->json(['message' => 'Password changed. Log in with your new password.']);
    }
}
