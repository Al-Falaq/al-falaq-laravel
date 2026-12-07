<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter;
use AlFalaq\AlFalaq\Moon\Services\CrescentCalculator;
use AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\Laravel\AlFalaqConfiguration;
use AlFalaq\Laravel\Clock\LaravelClock;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use PHPUnit\Framework\Attributes\DataProvider;

final class BindingTest extends TestCase
{
    /**
     * @return array<string, array{class-string}>
     */
    public static function singletonBindings(): array
    {
        return [
            'config reader' => [ConfigurationContract::class],
            'clock' => [Clock::class],
            'parameter factory' => [CalculationParametersFactory::class],
            'coordinate factory' => [CoordinatesFactory::class],
            'next prayer' => [NextPrayerResolver::class],
            'qibla' => [QiblaCalculator::class],
            'crescent' => [CrescentCalculator::class],
            'hijri converter' => [GregorianToHijriConverter::class],
        ];
    }

    /**
     * @param  class-string  $abstract
     */
    #[DataProvider('singletonBindings')]
    public function test_singleton_bindings_resolve_to_the_same_instance(string $abstract): void
    {
        $first = $this->app->make($abstract);
        $second = $this->app->make($abstract);

        self::assertSame($first, $second);
    }

    public function test_config_reader_resolves_to_the_package_implementation(): void
    {
        self::assertInstanceOf(AlFalaqConfiguration::class, $this->app->make(ConfigurationContract::class));
        self::assertInstanceOf(LaravelClock::class, $this->app->make(Clock::class));
    }

    public function test_prayer_calculator_and_timetable_are_transient(): void
    {
        self::assertNotSame(
            $this->app->make(PrayerTimesCalculator::class),
            $this->app->make(PrayerTimesCalculator::class),
        );
        self::assertNotSame(
            $this->app->make(TimetableService::class),
            $this->app->make(TimetableService::class),
        );
    }
}
