<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

/** Resolves single-day prayer schedules from configured or caller inputs. */
final readonly class PrayerTimesService
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private CalculationParametersFactory $parameters,
        private CoordinatesFactory $coordinates,
        private CivilDateResolver $dates,
    ) {}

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
    ): PrayerSchedule {
        $resolved = $this->parameters($parameters);

        return PrayerTimesCalculator::defaultFor($resolved)->calculate(
            $this->observer($coordinates),
            $this->dates->resolve($date, $zone),
            $resolved,
        );
    }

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
    ): PrayerCalculationOutcome {
        $resolved = $this->parameters($parameters);

        return PrayerTimesCalculator::defaultFor($resolved)->calculateWithMetadata(
            $this->observer($coordinates),
            $this->dates->resolve($date, $zone),
            $resolved,
        );
    }

    /** @param  CalculationParameters|array<string, mixed>|null  $parameters */
    private function parameters(CalculationParameters|array|null $parameters): CalculationParameters
    {
        return $parameters instanceof CalculationParameters
            ? $parameters
            : $this->parameters->from(is_array($parameters) ? $parameters : []);
    }

    /**
     * Resolve the observer location from the call or, only when omitted, config.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    private function observer(Coordinates|array|null $coordinates): Coordinates
    {
        return $this->coordinates->requireCoordinates(
            $coordinates,
            $coordinates === null ? $this->configuration->coordinates() : null,
        );
    }
}
