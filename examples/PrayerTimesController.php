<?php

declare(strict_types=1);

namespace AlFalaq\Examples;

use AlFalaq\Laravel\Services\PrayerTimesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Minimal controller: one request-scoped single-day schedule, rendered in the observer's zone. */
final class PrayerTimesController
{
    public function __invoke(Request $request, PrayerTimesService $prayerTimes): JsonResponse
    {
        $zoneName = $request->query('zone', 'Asia/Kuala_Lumpur');

        if (! is_string($zoneName) || ! in_array($zoneName, \DateTimeZone::listIdentifiers(), true)) {
            return response()->json(['message' => 'Invalid timezone.'], 422);
        }

        $zone = new \DateTimeZone($zoneName);

        // Carbon is accepted at the edge; the core receives only core value objects.
        // No clock is read inside the core, and no cache is touched.
        $schedule = $prayerTimes->prayerTimes(
            coordinates: [3.1390, 101.6869],
            date: now($zoneName),
            parameters: ['method' => 'jakim'],
            zone: $zone,
        );

        return response()->json($schedule->forZone($zone)->toArray());
    }
}
