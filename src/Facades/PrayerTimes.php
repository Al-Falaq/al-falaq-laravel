<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\Laravel\Services\PrayerTimesService;
use Illuminate\Support\Facades\Facade;

/**
 * Thin front door to the focused prayer-times service.
 *
 * @method static PrayerSchedule prayerTimes(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, CalculationParameters|array<string, mixed>|null $parameters = null, ?\DateTimeZone $zone = null)
 * @method static PrayerCalculationOutcome prayerTimesWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, CalculationParameters|array<string, mixed>|null $parameters = null, ?\DateTimeZone $zone = null)
 *
 * @see PrayerTimesService
 */
final class PrayerTimes extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PrayerTimesService::class;
    }
}
