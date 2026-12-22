<?php

namespace App\Http\Controllers\Web\App;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Api\ProfileController as ApiProfileController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\MalaysianMobile;
use App\Services\ReportService;
use App\Support\DealRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Web app: my profile, password, photo, bank details, another user's trust profile, and "report this user". */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('app.profile', ['user' => $request->user()]);
    }

    /** PUT /app/profile { phone, name? } - the name is locked once verified (it must match the IC). */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'phone' => ['required', 'string', new MalaysianMobile],
            'name' => ['sometimes', 'string', 'max:255'],
        ]);
        if (isset($data['name']) && $data['name'] !== $user->name && $user->isVerified()) {
            throw new BusinessRuleException('Your name is locked because it was verified against your IC.', 'NAME_LOCKED', 403);
        }

        $user->fill($data)->save();

        return back()->with('success', 'Profile saved.');
    }

    /** PUT /app/profile/password - also signs out the Android app on every phone (tokens deleted). */
    public function password(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', Password::min(8), 'different:current_password'],
        ]);
        $user = $request->user();

        $user->password = $request->input('password'); // hashed by the model cast
        $user->save();
        $user->tokens()->delete();       // phones must sign in again
        $user->deviceTokens()->delete(); // and stop getting notifications until they do

        return back()->with('success', 'Password changed. The app on your phones has been signed out.');
    }

    public function uploadAvatar(Request $request): RedirectResponse
    {
        app(ApiProfileController::class)->uploadAvatar($request); // same rules and storage as the app

        return back()->with('success', 'Profile photo saved.');
    }

    public function deleteAvatar(Request $request): RedirectResponse
    {
        app(ApiProfileController::class)->deleteAvatar($request);

        return back()->with('success', 'Profile photo removed.');
    }

    public function payout(Request $request): View
    {
        return view('app.payout', ['user' => $request->user()]);
    }

    /** PUT /app/payout { bank_name, account_holder, account_number, password } - the password stands in for the fingerprint. */
    public function savePayout(Request $request): RedirectResponse
    {
        $data = $request->validate([...DealRules::payout(), 'password' => ['required', 'current_password:web']]);

        $request->user()->savePayoutDetails($data['bank_name'], $data['account_holder'], $data['account_number']);

        return redirect()->route('app.payout')->with('success', 'Bank account saved. You can now be the seller in a deal.');
    }

    /** Another user's trust profile: the same data and the same "who may see it" rule as GET /api/users/{id}/profile. */
    public function trustProfile(Request $request, User $user): View
    {
        $p = app(ApiProfileController::class)->show($request, $user)->getData(true)['data'];

        return view('app.user', ['p' => $p, 'subject' => $user, 'dealId' => (int) $request->query('deal') ?: null]);
    }

    public function report(Request $request, User $user, ReportService $reports): RedirectResponse
    {
        $data = $request->validate(DealRules::report()); // ReportService checks who may report whom

        $reports->create($request->user(), $user, $data['reason'], $data['description'], $data['deal_id'] ?? null, $request->file('photos', []));

        return back()->with('success', 'Report sent. An admin will look at it.');
    }
}
