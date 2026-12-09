<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter;
use AlFalaq\AlFalaq\Moon\Services\CrescentCalculator;
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\AlFalaqConfiguration;
use AlFalaq\Laravel\Caching\TimetableCache;
use AlFalaq\Laravel\Clock\LaravelClock;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use AlFalaq\Laravel\Services\AlFalaqManager;
use AlFalaq\Laravel\Services\CalendarRegistry;
use AlFalaq\Laravel\Services\CivilDateResolver;
use AlFalaq\Laravel\Services\HijriService;
use AlFalaq\Laravel\Services\MoonService;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;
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
            'calendar registry' => [CalendarRegistry::class],
            'timetable cache' => [TimetableCache::class],
            'date resolver' => [CivilDateResolver::class],
            'prayer-times service' => [PrayerTimesService::class],
            'qibla service' => [QiblaService::class],
            'moon service' => [MoonService::class],
            'hijri service' => [HijriService::class],
            'aggregate contract' => [AlFalaqService::class],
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
        self::assertInstanceOf(AlFalaqManager::class, $this->app->make(AlFalaqService::class));
        self::assertInstanceOf(MoonService::class, $this->app->make(MoonService::class));
        self::assertInstanceOf(HijriService::class, $this->app->make(HijriService::class));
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

    public function test_timetable_honours_per_call_parameters(): void
    {
        $timetable = $this->app->make(TimetableService::class);
        $factory = $this->app->make(CalculationParametersFactory::class);
        $coordinates = Coordinates::fromDegrees(60.0, 17.0);

        $configParameters = $factory->from();
        $callParameters = $factory->from(['high_latitude_rule' => 'seventh_of_night']);

        $configFajr = $timetable->monthly($coordinates, 2025, 6, $configParameters)[14]
            ->timeFor(Prayer::FAJR)
            ->format('H:i:s');
        $callFajr = $timetable->monthly($coordinates, 2025, 6, $callParameters)[14]
            ->timeFor(Prayer::FAJR)
            ->format('H:i:s');
        $derivedFajr = PrayerTimesCalculator::defaultFor($callParameters)
            ->calculate($coordinates, CivilDate::fromYmd(2025, 6, 15), $callParameters)
            ->timeFor(Prayer::FAJR)
            ->format('H:i:s');

        self::assertNotSame($configFajr, $callFajr);
        self::assertSame($derivedFajr, $callFajr);
    }
}
