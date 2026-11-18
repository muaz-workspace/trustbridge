<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Stripe Checkout sends the buyer's browser here when they finish or cancel.
 *
 * This page DOES NOT change the deal (core rule 5): anyone could open this URL.
 * It only sends the user back into the Android app; the app then refreshes the deal
 * and waits for the webhook to mark it FUNDS_HELD.
 */
class AppReturnController extends Controller
{
    public function payment(Request $request, int $deal, string $result): View
    {
        return view('return-to-app', [
            'title' => $result === 'success' ? 'Payment submitted' : 'Payment cancelled',
            'message' => $result === 'success'
                ? 'Go back to TrustBridge. Your deal will show Funds Held once Stripe confirms the payment.'
                : 'No money was taken. You can go back to TrustBridge and tap Pay again.',
            'appLink' => "trustbridge://deals/{$deal}",
        ]);
    }

    /**
     * Share link https://<server>/join/ABC123. Only reached when Android did NOT open the app by itself
     * (app not installed, or link opened on a computer). The button opens trustbridge://join/ABC123.
     *
     * We do not look the code up here: showing "this deal exists" or its title to anyone with the URL
     * would leak deals. The app shows the details after login (GET /api/deals/code/{code}, verified users).
     */
    public function join(string $code): View
    {
        $code = strtoupper($code);

        return view('return-to-app', [
            'title' => 'Join a TrustBridge deal',
            'message' => 'Someone invited you to a deal. Open it in the TrustBridge app to see the item and the other person before you accept.',
            'code' => $code,
            'appLink' => "trustbridge://join/{$code}",
            'buttonText' => 'Open in TrustBridge',
            'hint' => 'No app yet? Install TrustBridge, then tap Join deal and enter the code above.',
        ]);
    }

    /** GET /.well-known/assetlinks.json (Android App Links). Empty list until ANDROID_CERT_SHA256 is set. */
    public function assetLinks(): JsonResponse
    {
        $fingerprints = config('trustbridge.android_cert_sha256');

        return response()->json($fingerprints ? [[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => config('trustbridge.android_package'),
                'sha256_cert_fingerprints' => $fingerprints,
            ],
        ]] : []);
    }
}
