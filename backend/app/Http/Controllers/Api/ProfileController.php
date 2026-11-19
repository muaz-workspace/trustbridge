<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Deal;
use App\Models\User;
use App\Services\AreaResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A14 Profile features:
 *   my summary, edit phone (and name while not verified), change password, profile photo,
 *   and the PUBLIC trust profile of another user (rating, reviews, history).
 */
class ProfileController extends Controller
{
    /** Money is held by Stripe in these states. */
    private const HELD = Deal::HELD_STATUSES; // paid, not yet released or refunded

    /** GET /api/me/summary */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $asBuyer = Deal::where('buyer_id', $user->id);
        $asSeller = Deal::where('seller_id', $user->id);

        return response()->json([
            'buying' => (clone $asBuyer)->count(),
            'selling' => (clone $asSeller)->count(),
            'completed' => Deal::where(fn ($q) => $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id))
                ->where('status', Deal::STATUS_COMPLETED)->count(),
            // As buyer: my money held safely by TrustBridge right now
            'held_for_my_purchases' => number_format((float) (clone $asBuyer)->whereIn('status', self::HELD)->sum('price'), 2, '.', ''),
            // As seller: paid by the buyer, not yet transferred to my bank
            'waiting_to_be_paid_to_me' => number_format((float) (clone $asSeller)
                ->where(fn ($q) => $q->whereIn('status', self::HELD)
                    ->orWhere(fn ($q) => $q->where('status', Deal::STATUS_COMPLETED)->whereNull('seller_paid_at')))
                ->sum('price'), 2, '.', ''),
            'unread_notifications' => $user->inboxMessages()->whereNull('read_at')->count(),
            'paid_out_to_me' => number_format((float) (clone $asSeller)->whereNotNull('seller_paid_at')->sum('price'), 2, '.', ''),
        ]);
    }

    /** PUT /api/me  { phone, name? } - the name can only change while NOT verified (it must match the IC). */
    public function update(Request $request): UserResource
    {
        $user = $request->user();
        $data = $request->validate([
            'phone' => ['required', 'string', new \App\Rules\MalaysianMobile], // saved as +60123456789
            'name' => ['sometimes', 'string', 'max:255'],
        ]);

        if (isset($data['name']) && $data['name'] !== $user->name && $user->isVerified()) {
            throw new BusinessRuleException('Your name is locked because it was verified against your IC.', 'NAME_LOCKED', 403);
        }

        $user->fill($data)->save();

        return new UserResource($user);
    }

    /**
     * PUT /api/me/password  { current_password, password, password_confirmation }
     * Logs out every OTHER device (their tokens are deleted); this phone stays logged in.
     */
    public function password(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'confirmed', Password::min(8), 'different:current_password'],
        ]);
        $user = $request->user();

        $user->password = $request->input('password'); // hashed by the model cast
        $user->save();

        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();
        $user->deviceTokens()->delete(); // stop notifications to old phones; this phone re-registers on next start

        return response()->json(['message' => 'Password changed. Other devices have been logged out.']);
    }

    /** POST /api/me/avatar (multipart: avatar) */
    public function uploadAvatar(Request $request): UserResource
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120']]);
        $user = $request->user();

        $old = $user->avatar_path;
        $user->avatar_path = $request->file('avatar')->store("avatars/{$user->id}", 'local');
        $user->save();
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return new UserResource($user);
    }

    /** DELETE /api/me/avatar */
    public function deleteAvatar(Request $request): UserResource
    {
        $user = $request->user();
        if ($user->avatar_path) {
            Storage::disk('local')->delete($user->avatar_path);
            $user->avatar_path = null;
            $user->save();
        }

        return new UserResource($user);
    }

    /**
     * PUT /api/me/location  { "latitude": 2.9927, "longitude": 101.7909 }
     *
     * The phone sends its GPS position ONCE. The server turns it into "Kajang, Selangor" (AreaResolver)
     * and saves only that text + the time. The coordinates are not saved or logged anywhere, so we cannot
     * leak where someone lives. The user cannot type the area, so the other party can trust it more.
     */
    public const LOCATION_SAVES_PER_HOUR = 10;

    public function updateLocation(Request $request, AreaResolver $resolver): UserResource
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric'],
            'longitude' => ['required', 'numeric'],
        ]);
        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];

        // Rough box around Malaysia (Peninsular + Sabah + Sarawak) first, then the resolver does the exact check.
        // One plain message for both cases (the app shows it on the Location screen).
        $inBox = $lat >= 0.5 && $lat <= 7.6 && $lng >= 99.5 && $lng <= 119.5;
        $area = $inBox ? $resolver->resolve($lat, $lng) : null;
        if ($area === null) {
            throw ValidationException::withMessages(['latitude' => 'Your location is not in Malaysia.']);
        }

        $user = $request->user();

        // 10 saved updates per hour (failed attempts above do not count here).
        $key = 'location-saves:'.$user->id;
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, self::LOCATION_SAVES_PER_HOUR)) {
            throw new \Illuminate\Http\Exceptions\ThrottleRequestsException('Too Many Attempts.');
        }
        \Illuminate\Support\Facades\RateLimiter::hit($key, 3600);

        $user->forceFill(['location_area' => $area, 'location_updated_at' => now()])->save();

        return new UserResource($user);
    }

    /** DELETE /api/me/location - stop showing my area. */
    public function deleteLocation(Request $request): UserResource
    {
        $user = $request->user();
        $user->forceFill(['location_area' => null, 'location_updated_at' => null])->save();

        return new UserResource($user);
    }

    /** GET /api/files/avatars/{user}?signature=... (signed link, like the deal photos) */
    public function avatar(User $user): BinaryFileResponse
    {
        abort_unless($user->avatar_path && Storage::disk('local')->exists($user->avatar_path), 404);

        return response()->file(Storage::disk('local')->path($user->avatar_path), ['Cache-Control' => 'private, max-age=3600']);
    }

    /** GET /api/users/{user}/profile - public trust profile (only for people with a reason to see it). */
    public function show(Request $request, User $user): JsonResponse
    {
        if ($user->isAdmin() || ! $user->profileVisibleTo($request->user())) {
            throw new BusinessRuleException('You can only view the profile of someone you have a deal with.', 'PROFILE_NOT_VISIBLE', 403);
        }

        $involved = fn ($q) => $q->where('seller_id', $user->id)->orWhere('buyer_id', $user->id);
        $reviews = $user->reviewsReceived()->with(['reviewer', 'deal'])->latest()->limit(20)->get();

        return response()->json(['data' => [
            'id' => $user->id,
            'is_me' => $user->id === $request->user()->id, // the app hides "Report this user" on your own profile
            'name' => $user->name,
            'avatar_url' => $user->avatarUrl(),
            'is_verified' => $user->isVerified(),
            'is_flagged' => $user->isFlagged(),
            'member_since' => $user->created_at,
            'area' => $user->location_area,     // "Kajang, Selangor" from the phone's GPS (AreaResolver), or null
            'area_updated_at' => $user->location_updated_at, // when it was detected
            'rating' => $user->ratingSummary(),
            'deals_completed' => Deal::where($involved)->where('status', Deal::STATUS_COMPLETED)->count(),
            'deals_as_seller' => Deal::where('seller_id', $user->id)->whereNotIn('status', [Deal::STATUS_PENDING_ACCEPTANCE, Deal::STATUS_CANCELLED])->count(),
            'disputes' => \App\Models\Dispute::whereHas('deal', $involved)->count(),
            'reviews' => $reviews->map(fn ($r) => [
                'rating' => $r->rating,
                'comment' => $r->comment,
                'from' => $r->reviewer->name,
                'as' => $r->deal->seller_id === $user->id ? 'seller' : 'buyer', // what this user was in that deal
                'at' => $r->created_at,
            ]),
        ]]);
    }
}
