<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Contracts;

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
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

interface AlFalaqService
{
    /**
     * Resolve one day of prayer instants in UTC.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function prayerTimes(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerSchedule;

    /**
     * Resolve one day of prayer instants with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function prayerTimesWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerCalculationOutcome;

    /**
     * Resolve the Qibla bearing and distance for an observer.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult;

    /**
     * Resolve the Qibla bearing and distance with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function qiblaWithMetadata(
        Coordinates|array|null $coordinates = null,
        ?string $model = null,
    ): QiblaCalculationOutcome;

    /**
     * Resolve calculation parameters from the configured preset plus overrides.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function parameters(array $overrides = []): CalculationParameters;

    /** Resolve a Hijri calendar by its §8.3 key. */
    public function calendar(string $key): HijriCalendar;

    /**
     * Resolve sun/moon geometry at local sunset.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function crescentGeometry(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentGeometry;

    /**
     * Resolve the four criterion verdicts at local sunset.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @return array<string, CrescentVerdict>
     */
    public function crescentVerdicts(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): array;

    /**
     * Convert one instant into a Hijri date.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function hijri(
        \DateTimeInterface|string $instant,
        string|HijriCalendar|null $calendar = null,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        bool $sunset = false,
        ?OffsetStore $offsets = null,
        ?\DateTimeZone $zone = null,
    ): HijriDate;

    /**
     * Resolve sunset geometry with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function crescentGeometryWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentGeometryOutcome;

    /**
     * Resolve geometry and all four verdicts with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function crescentEvaluationWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentEvaluationOutcome;

    /**
     * Convert one instant into a Hijri date with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function hijriWithMetadata(
        \DateTimeInterface|string $instant,
        string|HijriCalendar|null $calendar = null,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        bool $sunset = false,
        ?OffsetStore $offsets = null,
        ?\DateTimeZone $zone = null,
    ): HijriCalculationOutcome;

    /**
     * Resolve one calendar month of UTC prayer schedules, optionally cached.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     * @return list<PrayerSchedule>
     */
    public function timetable(
        int $year,
        int $month,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        ?string $cacheDiscriminator = null,
    ): array;

    /** Resolve the upcoming prayer across today and tomorrow with a fakeable clock. */
    public function nextPrayer(
        PrayerSchedule $today,
        PrayerSchedule $tomorrow,
        ?\DateTimeInterface $now = null,
    ): NextPrayer;

    /**
     * Resolve Sunnah night markers for one observer and civil date.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function sunnah(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): SunnahTimes;

    /**
     * Resolve one calendar month of per-day provenance envelopes, never cached.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     * @return list<PrayerCalculationOutcome>
     */
    public function timetableWithMetadata(
        int $year,
        int $month,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        ?string $cacheDiscriminator = null,
    ): array;
}
