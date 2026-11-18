<?php

namespace App\Services;

/**
 * Turns a GPS position into an approximate area like "Kajang, Selangor".
 *
 * Done on the SERVER (not the phone) so a user cannot simply send any text they like:
 * the area always comes from the list in resources/geo/malaysia-areas.json.
 *   1. State  = the state boundary (polygon) the point falls inside.
 *   2. Town   = the nearest town (10,000+ people) in that state, within 30 km.
 *               None that close (e.g. deep in Sarawak) -> just the state.
 * The coordinates are only used for this lookup. They are never saved or logged.
 */
class AreaResolver
{
    private const TOWN_MAX_KM = 30;

    /** Outside every state boundary: only accept a town this close (coast / islands), so Singapore is not "Johor Bahru". */
    private const COAST_MAX_KM = 8;

    private ?array $data = null;

    /** "Kajang, Selangor", "Kuala Lumpur", "Sarawak" - or null when the point is not in Malaysia. */
    public function resolve(float $lat, float $lng): ?string
    {
        $state = $this->stateAt($lat, $lng);

        // Points on the coast can fall just outside the simplified boundary: use a very near town's state.
        $town = $this->nearestTown($lat, $lng, $state, $state === null ? self::COAST_MAX_KM : self::TOWN_MAX_KM);
        if ($state === null) {
            if ($town === null) {
                return null;
            }
            $state = $town['state'];
        }

        if ($town === null || strcasecmp($town['name'], $state) === 0) {
            return $state; // e.g. "Putrajaya", not "Putrajaya, Putrajaya"
        }

        return "{$town['name']}, {$state}";
    }

    private function stateAt(float $lat, float $lng): ?string
    {
        foreach ($this->data()['states'] as $state) {
            foreach ($state['polygons'] as $polygon) {
                if ($this->insidePolygon($lng, $lat, $polygon)) {
                    return $state['name'];
                }
            }
        }

        return null;
    }

    /**
     * Ray casting: draw a line from the point to the right and count how many edges it crosses.
     * Odd = inside. Holes (ring 1, 2, ...) flip it back to outside, so the same count works for them.
     */
    private function insidePolygon(float $x, float $y, array $rings): bool
    {
        $inside = false;
        foreach ($rings as $ring) {
            $n = count($ring);
            for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
                [$xi, $yi] = $ring[$i];
                [$xj, $yj] = $ring[$j];
                if ((($yi > $y) !== ($yj > $y)) && ($x < ($xj - $xi) * ($y - $yi) / ($yj - $yi) + $xi)) {
                    $inside = ! $inside;
                }
            }
        }

        return $inside;
    }

    /** Nearest town within $maxKm, only in $state when the state is known. */
    private function nearestTown(float $lat, float $lng, ?string $state, float $maxKm): ?array
    {
        $best = null;
        $bestKm = $maxKm;
        foreach ($this->data()['towns'] as $town) {
            if ($state !== null && $town['state'] !== $state) {
                continue;
            }
            $km = $this->distanceKm($lat, $lng, $town['lat'], $town['lng']);
            if ($km <= $bestKm) {
                $best = $town;
                $bestKm = $km;
            }
        }

        return $best;
    }

    /** Haversine: distance on the Earth's surface. */
    private function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * asin(min(1, sqrt($a)));
    }

    private function data(): array
    {
        return $this->data ??= json_decode(file_get_contents(resource_path('geo/malaysia-areas.json')), true);
    }
}
