<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;

final class ParityTest extends TestCase
{
    private function coordinates(): Coordinates
    {
        return Coordinates::fromDegrees(3.1390, 101.6869);
    }

    private function date(): CivilDate
    {
        return CivilDate::fromYmd(2025, 3, 1);
    }

    public function test_parameters_match_the_factory(): void
    {
        $overrides = ['method' => 'egyptian', 'madhab' => 'hanafi', 'fajr_angle' => 19.5];

        self::assertEquals(
            $this->app->make(CalculationParametersFactory::class)->from($overrides),
            $this->app->make(AlFalaqService::class)->parameters($overrides),
        );
    }

    public function test_prayer_times_match_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $date = $this->date();
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);

        $expected = PrayerTimesCalculator::defaultFor($parameters)
            ->calculate($coordinates, $date, $parameters)
            ->toArray();

        self::assertSame($expected, $this->app->make(PrayerTimesService::class)
            ->prayerTimes($coordinates, $date, $parameters)->toArray());
        self::assertSame($expected, $this->app->make(AlFalaqService::class)
            ->prayerTimes($coordinates, $date, $parameters)->toArray());
    }

    public function test_prayer_metadata_matches_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $date = $this->date();
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);

        $expected = PrayerTimesCalculator::defaultFor($parameters)
            ->calculateWithMetadata($coordinates, $date, $parameters)->toArray();

        self::assertSame(
            $expected,
            $this->app->make(PrayerTimesService::class)
                ->prayerTimesWithMetadata($coordinates, $date, $parameters)->toArray(),
        );
        self::assertSame(
            $expected,
            $this->app->make(AlFalaqService::class)
                ->prayerTimesWithMetadata($coordinates, $date, $parameters)->toArray(),
        );
    }

    public function test_qibla_models_match_direct_core_calls(): void
    {
        $coordinates = $this->coordinates();

        self::assertSame(
            QiblaCalculator::default()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates)->toArray(),
        );
        self::assertSame(
            QiblaCalculator::default()->calculate($coordinates)->toArray(),
            $this->app->make(AlFalaqService::class)->qibla($coordinates)->toArray(),
        );
        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates, 'wgs84')->toArray(),
        );
        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(AlFalaqService::class)->qibla($coordinates, 'wgs84')->toArray(),
        );
    }

    public function test_qibla_metadata_matches_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();

        $expected = QiblaCalculator::wgs84()->calculateWithMetadata($coordinates)->toArray();

        self::assertSame(
            $expected,
            $this->app->make(QiblaService::class)->qiblaWithMetadata($coordinates, 'wgs84')->toArray(),
        );
        self::assertSame(
            $expected,
            $this->app->make(AlFalaqService::class)->qiblaWithMetadata($coordinates, 'wgs84')->toArray(),
        );
    }
}
