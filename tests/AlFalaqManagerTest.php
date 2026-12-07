<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\AlFalaqManager;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;

final class AlFalaqManagerTest extends TestCase
{
    public function test_resolves_the_manager_as_the_aggregate_contract(): void
    {
        self::assertInstanceOf(AlFalaqManager::class, $this->app->make(AlFalaqService::class));
    }

    public function test_delegates_prayer_times_and_qibla_to_focused_services(): void
    {
        $manager = $this->app->make(AlFalaqService::class);
        $date = CivilDate::fromYmd(2025, 3, 1);

        self::assertSame(
            $this->app->make(PrayerTimesService::class)
                ->prayerTimes(date: $date)->toArray(),
            $manager->prayerTimes(date: $date)->toArray(),
        );
        self::assertSame(
            $this->app->make(QiblaService::class)->qibla()->toArray(),
            $manager->qibla()->toArray(),
        );
    }

    public function test_delegates_parameters_to_the_factory(): void
    {
        $manager = $this->app->make(AlFalaqService::class);
        $overrides = ['madhab' => 'hanafi'];

        self::assertEquals(
            $this->app->make(CalculationParametersFactory::class)->from($overrides),
            $manager->parameters($overrides),
        );
        self::assertInstanceOf(CalculationParameters::class, $manager->parameters());
    }
}
