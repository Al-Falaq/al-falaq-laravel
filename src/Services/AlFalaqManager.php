<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;

final readonly class AlFalaqManager implements AlFalaqService
{
    public function __construct(
        private PrayerTimesService $prayerTimes,
        private QiblaService $qibla,
        private CalculationParametersFactory $parameters,
    ) {}

    /**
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

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult
    {
        return $this->qibla->qibla($coordinates, $model);
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    public function qiblaWithMetadata(
        Coordinates|array|null $coordinates = null,
        ?string $model = null,
    ): QiblaCalculationOutcome {
        return $this->qibla->qiblaWithMetadata($coordinates, $model);
    }

    /** @param  array<string, mixed>  $overrides */
    public function parameters(array $overrides = []): CalculationParameters
    {
        return $this->parameters->from($overrides);
    }
}
