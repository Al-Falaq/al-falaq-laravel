<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Contracts;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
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
}
