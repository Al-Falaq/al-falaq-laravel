<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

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
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;

/** Aggregate implementation of the AlFalaqService contract (M1, M2 and M3 methods). */
final readonly class AlFalaqManager implements AlFalaqService
{
    public function __construct(
        private PrayerTimesService $prayerTimes,
        private QiblaService $qibla,
        private CalculationParametersFactory $parameters,
        private CalendarRegistry $calendars,
        private MoonService $moon,
        private HijriService $hijri,
    ) {}

    /**
     * Delegate a single-day prayer schedule to the focused service.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function prayerTimes(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerSchedule {
        return $this->prayerTimes->prayerTimes($coordinates, $date, $parameters, $zone);
    }

    /**
     * Delegate a single-day prayer outcome to the focused service.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function prayerTimesWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): PrayerCalculationOutcome {
        return $this->prayerTimes->prayerTimesWithMetadata($coordinates, $date, $parameters, $zone);
    }

    /**
     * Delegate a Qibla result to the focused service.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult
    {
        return $this->qibla->qibla($coordinates, $model);
    }

    /**
     * Delegate a Qibla outcome to the focused service.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function qiblaWithMetadata(
        Coordinates|array|null $coordinates = null,
        ?string $model = null,
    ): QiblaCalculationOutcome {
        return $this->qibla->qiblaWithMetadata($coordinates, $model);
    }

    /**
     * Resolve calculation parameters from config plus caller overrides.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function parameters(array $overrides = []): CalculationParameters
    {
        return $this->parameters->from($overrides);
    }

    /** Resolve a Hijri calendar by key through the registry. */
    public function calendar(string $key): HijriCalendar
    {
        return $this->calendars->resolve($key);
    }

    /**
     * Delegate sunset crescent geometry to the moon service.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function crescentGeometry(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentGeometry {
        return $this->moon->crescentGeometry($coordinates, $date, $zone);
    }

    /**
     * Delegate criterion verdicts to the moon service.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @return array<string, CrescentVerdict>
     */
    public function crescentVerdicts(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): array {
        return $this->moon->crescentVerdicts($coordinates, $date, $zone);
    }

    /**
     * Delegate one instant to the Hijri service.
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
    ): HijriDate {
        return $this->hijri->hijri($instant, $calendar, $coordinates, $parameters, $sunset, $offsets, $zone);
    }

    /**
     * Delegate sunset geometry with provenance to the moon service.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function crescentGeometryWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentGeometryOutcome {
        return $this->moon->crescentGeometryWithMetadata($coordinates, $date, $zone);
    }

    /**
     * Delegate geometry and verdicts with provenance to the moon service.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function crescentEvaluationWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentEvaluationOutcome {
        return $this->moon->crescentEvaluationWithMetadata($coordinates, $date, $zone);
    }

    /**
     * Delegate one instant with provenance to the Hijri service.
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
    ): HijriCalculationOutcome {
        return $this->hijri->hijriWithMetadata($instant, $calendar, $coordinates, $parameters, $sunset, $offsets, $zone);
    }

    /**
     * Delegate one calendar month to the prayer-times service.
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
    ): array {
        return $this->prayerTimes->timetable($year, $month, $coordinates, $parameters, $cacheDiscriminator);
    }

    /** Delegate next-prayer resolution with an optional explicit now. */
    public function nextPrayer(
        PrayerSchedule $today,
        PrayerSchedule $tomorrow,
        ?\DateTimeInterface $now = null,
    ): NextPrayer {
        return $this->prayerTimes->nextPrayer($today, $tomorrow, $now);
    }

    /**
     * Delegate Sunnah night markers to the prayer-times service.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function sunnah(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        CalculationParameters|array|null $parameters = null,
        ?\DateTimeZone $zone = null,
    ): SunnahTimes {
        return $this->prayerTimes->sunnah($coordinates, $date, $parameters, $zone);
    }

    /**
     * Delegate one month of per-day provenance envelopes to the prayer-times service.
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
    ): array {
        return $this->prayerTimes->timetableWithMetadata($year, $month, $coordinates, $parameters, $cacheDiscriminator);
    }
}
