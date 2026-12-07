<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use Illuminate\Support\Facades\Facade;

/**
 * Thin front door to the aggregate AlFalaqService contract.
 *
 * @method static PrayerSchedule prayerTimes(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, CalculationParameters|array<string, mixed>|null $parameters = null, ?\DateTimeZone $zone = null)
 * @method static PrayerCalculationOutcome prayerTimesWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, CalculationParameters|array<string, mixed>|null $parameters = null, ?\DateTimeZone $zone = null)
 * @method static QiblaResult qibla(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, ?string $model = null)
 * @method static QiblaCalculationOutcome qiblaWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, ?string $model = null)
 * @method static CalculationParameters parameters(array<string, mixed> $overrides = [])
 *
 * @see AlFalaqService
 */
final class AlFalaq extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return AlFalaqService::class;
    }
}
