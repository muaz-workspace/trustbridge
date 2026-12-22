<?php

namespace App\Http\Controllers\Web\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\SiteController;
use App\Rules\MalaysianMobile;
use App\Services\LocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Web app: the Add phone page (new Google accounts), location (from the browser's GPS) and the verification status page.
 * Verification itself (IC photos + 15-second face video) is done in the Android app only,
 * because the liveness check and the IC photo check run on the phone (ML Kit).
 */
class AccountController extends Controller
{
    /** GET /app/phone - only for an account without a phone (made by "Continue with Google"). */
    public function showPhone(Request $request): View|RedirectResponse
    {
        if (filled($request->user()->phone)) {
            return redirect()->route('app.home');
        }

        return view('app.phone');
    }

    /** PUT /app/phone - same rule as register and PUT /api/me (saved as +60123456789). Then the location, like after register. */
    public function savePhone(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', new MalaysianMobile]]);
        $request->user()->update(['phone' => $data['phone']]);

        return redirect()->route('app.location')->with('success', 'Phone number saved. Next: share your location.');
    }

    public function showLocation(Request $request): View
    {
        return view('app.location', ['user' => $request->user()]);
    }

    /**
     * POST /app/location  { latitude, longitude } - sent once by the page's script from navigator.geolocation.
     * Same LocationService as the app: only "Kajang, Selangor" and the time are saved.
     * A browser cannot tell a fake GPS position from a real one (the app can), so the web is a weaker check.
     */
    public function saveLocation(Request $request, LocationService $locations): RedirectResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
        ]);

        $user = $locations->save($request->user(), (float) $data['latitude'], (float) $data['longitude']);

        return redirect()->intended(route('app.home'))->with('success', "Location saved: {$user->location_area}.");
    }

    public function verification(Request $request): View
    {
        return view('app.verification', [
            'user' => $request->user(),
            'latest' => $request->user()->latestVerification,
            'apk' => SiteController::apkInfo(),
        ]);
    }
}
