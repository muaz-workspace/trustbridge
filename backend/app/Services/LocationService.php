<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Saves where a user is, from one GPS reading (the app's GPS chip, or the browser's location on the web app).
 *
 * The coordinates are turned into "Kajang, Selangor" by AreaResolver and then thrown away:
 * only that text and the time are saved, never the coordinates (they are not logged either).
 * Used by PUT /api/me/location (app) and POST /app/location (web app).
 */
class LocationService
{
    /** Saved updates per user per hour. Failed attempts (outside Malaysia) do not count. */
    public const SAVES_PER_HOUR = 10;

    public function __construct(private readonly AreaResolver $resolver) {}

    public function save(User $user, float $lat, float $lng): User
    {
        // Rough box around Malaysia (Peninsular + Sabah + Sarawak) first, then the resolver does the exact check.
        $inBox = $lat >= 0.5 && $lat <= 7.6 && $lng >= 99.5 && $lng <= 119.5;
        $area = $inBox ? $this->resolver->resolve($lat, $lng) : null;
        if ($area === null) {
            throw ValidationException::withMessages(['latitude' => 'Your location is not in Malaysia.']);
        }

        $key = 'location-saves:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::SAVES_PER_HOUR)) {
            throw new ThrottleRequestsException('Too Many Attempts.');
        }
        RateLimiter::hit($key, 3600);

        $user->forceFill(['location_area' => $area, 'location_updated_at' => now()])->save();

        return $user;
    }
}
