<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\PrayerTimesService;
use Illuminate\Support\Facades\Date;

final class PrayerTimesServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_uses_configured_coordinates_date_and_parameters(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $date = CivilDate::fromYmd(2025, 3, 1);

        $actual = $service->prayerTimes(date: $date)->toArray();
        $expected = PrayerTimesCalculator::defaultFor(
            $this->app->make(CalculationParametersFactory::class)->from(),
        )->calculate(Coordinates::fromDegrees(3.1390, 101.6869), $date,
            $this->app->make(CalculationParametersFactory::class)->from(),
        )->toArray();

        self::assertSame($expected, $actual);
    }

    public function test_per_call_parameters_select_the_calculator_strategy(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $date = CivilDate::fromYmd(2025, 6, 15);
        $coordinates = Coordinates::fromDegrees(60.0, 17.0);

        $configured = $service->prayerTimes($coordinates, $date);
        $overridden = $service->prayerTimes(
            $coordinates,
            $date,
            ['high_latitude_rule' => 'seventh_of_night'],
        );

        $expected = PrayerTimesCalculator::defaultFor(
            $this->app->make(CalculationParametersFactory::class)->from([
                'high_latitude_rule' => 'seventh_of_night',
            ]),
        )->calculate(
            $coordinates,
            $date,
            $this->app->make(CalculationParametersFactory::class)->from([
                'high_latitude_rule' => 'seventh_of_night',
            ]),
        )->timeFor(Prayer::FAJR)->format('H:i:s');

        self::assertNotSame(
            $configured->timeFor(Prayer::FAJR)->format('H:i:s'),
            $overridden->timeFor(Prayer::FAJR)->format('H:i:s'),
        );
        self::assertSame($expected, $overridden->timeFor(Prayer::FAJR)->format('H:i:s'));
    }

    public function test_explicit_coordinates_ignore_invalid_configured_coordinates(): void
    {
        $this->app['config']->set('alfalaq.coordinates', 'not-a-pair');
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();

        self::assertSame(
            PrayerTimesCalculator::defaultFor($parameters)
                ->calculate($coordinates, $date, $parameters)->toArray(),
            $this->app->make(PrayerTimesService::class)
                ->prayerTimes($coordinates, $date, $parameters)->toArray(),
        );
    }

    public function test_metadata_sibling_returns_the_core_outcome(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            PrayerTimesCalculator::defaultFor($parameters)
                ->calculateWithMetadata($coordinates, $date, $parameters)->toArray(),
            $service->prayerTimesWithMetadata(date: $date)->toArray(),
        );
    }

    public function test_missing_coordinates_are_rejected(): void
    {
        $this->app['config']->set('alfalaq.coordinates', null);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('coordinates');

        $this->app->make(PrayerTimesService::class)->prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
    }
}
