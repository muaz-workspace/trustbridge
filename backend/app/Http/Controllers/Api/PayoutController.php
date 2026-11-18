<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Seller bank details. When a deal is COMPLETED the admin sends the money here.
 * (Replaces Stripe Connect onboarding, which Stripe does not allow for Malaysian
 * platforms that hold funds and release them later.)
 */
class PayoutController extends Controller
{
    /** GET /api/payout */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->summary($request->user()));
    }

    /** PUT /api/payout - fields: bank_name, account_holder, account_number */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:100'],
            'account_holder' => ['required', 'string', 'max:255'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{6,20}$/'], // digits only
        ]);

        $user = $request->user();
        $user->payout_bank_name = $data['bank_name'];
        $user->payout_account_holder = $data['account_holder'];
        $user->payout_account_number = $data['account_number']; // encrypted by the model cast
        $user->save();

        return response()->json($this->summary($user));
    }

    /** The full account number is never sent back, only the last 4 digits. */
    private function summary(User $user): array
    {
        return [
            'payout_ready' => $user->hasPayoutReady(),
            'bank_name' => $user->payout_bank_name,
            'account_holder' => $user->payout_account_holder,
            'account_number' => $user->maskedPayoutAccountNumber(),
        ];
    }
}
