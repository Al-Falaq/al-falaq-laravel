<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Hijri\Contracts\HijriCalendar;
use AlFalaq\AlFalaq\Hijri\Contracts\OffsetStore;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriCalculationOutcome;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriDate;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentEvaluationOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometry;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometryOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentVerdict;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\NextPrayer;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\Prayer\ValueObjects\SunnahTimes;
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
 * @method static HijriCalendar calendar(string $key)
 * @method static CrescentGeometry crescentGeometry(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static array<string, CrescentVerdict> crescentVerdicts(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static HijriDate hijri(\DateTimeInterface|string $instant, string|HijriCalendar|null $calendar = null, \AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, CalculationParameters|array<string, mixed>|null $parameters = null, bool $sunset = false, ?OffsetStore $offsets = null, ?\DateTimeZone $zone = null)
 * @method static CrescentGeometryOutcome crescentGeometryWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static CrescentEvaluationOutcome crescentEvaluationWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static HijriCalculationOutcome hijriWithMetadata(\DateTimeInterface|string $instant, string|HijriCalendar|null $calendar = null, \AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, CalculationParameters|array<string, mixed>|null $parameters = null, bool $sunset = false, ?OffsetStore $offsets = null, ?\DateTimeZone $zone = null)
 * @method static list<PrayerSchedule> timetable(int $year, int $month, \AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, CalculationParameters|array<string, mixed>|null $parameters = null, ?string $cacheDiscriminator = null)
 * @method static NextPrayer nextPrayer(PrayerSchedule $today, PrayerSchedule $tomorrow, ?\DateTimeInterface $now = null)
 * @method static SunnahTimes sunnah(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, CalculationParameters|array<string, mixed>|null $parameters = null, ?\DateTimeZone $zone = null)
 * @method static list<PrayerCalculationOutcome> timetableWithMetadata(int $year, int $month, \AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, CalculationParameters|array<string, mixed>|null $parameters = null, ?string $cacheDiscriminator = null)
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
