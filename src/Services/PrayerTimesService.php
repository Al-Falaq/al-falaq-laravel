<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Prayer\Enums\PolarCircleRule;
use AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\Services\SunnahCalculator;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\NextPrayer;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\Prayer\ValueObjects\SunnahTimes;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Caching\TimetableCache;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

/** Resolves single-day schedules, monthly timetables, next prayer and Sunnah markers. */
final readonly class PrayerTimesService
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private CalculationParametersFactory $parameters,
        private CoordinatesFactory $coordinates,
        private CivilDateResolver $dates,
        private TimetableService $timetable,
        private NextPrayerResolver $nextPrayer,
        private TimetableCache $cache,
        private Clock $clock,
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
    ): array {
        $observer = $this->observer($coordinates);
        $resolved = $this->parameters($parameters);
        $settings = $this->configuration->cache();
        $useCache = $settings['enabled']
            && ($cacheDiscriminator !== null || $this->cache->usesDefaultCalculator($this->timetable));

        if (! $useCache) {
            return $this->timetable->monthly($observer, $year, $month, $resolved);
        }

        $key = $this->cache->safeKey($observer, $year, $month, $resolved, $cacheDiscriminator, $settings['prefix']);

        if ($key === null) {
            return $this->timetable->monthly($observer, $year, $month, $resolved);
        }

        return $this->cache->remember(
            $key,
            fn (): array => $this->timetable->monthly($observer, $year, $month, $resolved),
            true,
            $settings['store'],
            $settings['ttl'],
            $year,
            $month,
            $resolved->polarCircleRule === PolarCircleRule::NEAREST_DAY,
        );
    }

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
    ): array {
        return $this->timetable->monthlyWithMetadata(
            $this->observer($coordinates),
            $year,
            $month,
            $this->parameters($parameters),
        );
    }

    /** Resolve the upcoming prayer across today and tomorrow with a fakeable clock. */
    public function nextPrayer(
        PrayerSchedule $today,
        PrayerSchedule $tomorrow,
        ?\DateTimeInterface $now = null,
    ): NextPrayer {
        $nowUtc = $now === null
            ? $this->clock->nowUtc()
            : \DateTimeImmutable::createFromInterface($now)->setTimezone(new \DateTimeZone('UTC'));

        return $this->nextPrayer->resolve($today, $tomorrow, $nowUtc);
    }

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
    ): SunnahTimes {
        $resolved = $this->parameters($parameters);

        return SunnahCalculator::fromCalculator(
            PrayerTimesCalculator::defaultFor($resolved),
            $this->observer($coordinates),
            $this->dates->resolve($date, $zone),
            $resolved,
        )->calculate();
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
