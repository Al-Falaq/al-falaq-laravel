<?php

declare(strict_types=1);

namespace AlFalaq\Examples;

use AlFalaq\Laravel\Facades\AlFalaq;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Minimal queued job: compute one opt-in cached monthly timetable. */
final class MonthlyTimetableJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private int $year,
        private int $month,
    ) {}

    public function handle(): void
    {
        // Requires config('alfalaq.cache.enabled') === true. The discriminator
        // opts into caching and must be distinct per custom calculator.
        $month = AlFalaq::timetable(
            $this->year,
            $this->month,
            coordinates: [3.1390, 101.6869],
            parameters: ['method' => 'jakim'],
            cacheDiscriminator: 'my-mosque-v1',
        );

        // Persist $month in application code. Use timetableWithMetadata() when
        // per-day provenance is needed; those envelopes are never cached.
    }
}
