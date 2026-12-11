<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\Crescent;
use AlFalaq\Laravel\Facades\Hijri;
use AlFalaq\Laravel\Facades\PrayerTimes;
use AlFalaq\Laravel\Facades\Qibla;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\AlFalaqManager;
use AlFalaq\Laravel\Services\HijriService;
use AlFalaq\Laravel\Services\MoonService;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;
use Illuminate\Support\Facades\Facade;
use Mockery;

final class FacadeTest extends TestCase
{
    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        parent::tearDown();
    }

    public function test_each_facade_resolves_its_container_key(): void
    {
        self::assertInstanceOf(AlFalaqManager::class, AlFalaq::getFacadeRoot());
        self::assertInstanceOf(PrayerTimesService::class, PrayerTimes::getFacadeRoot());
        self::assertInstanceOf(QiblaService::class, Qibla::getFacadeRoot());
        self::assertInstanceOf(MoonService::class, Crescent::getFacadeRoot());
        self::assertInstanceOf(HijriService::class, Hijri::getFacadeRoot());
    }

    public function test_facades_are_mockable(): void
    {
        $schedule = PrayerTimesCalculator::defaultFor(
            $this->app->make(CalculationParametersFactory::class)->from(),
        )->calculate(
            Coordinates::fromDegrees(3.1390, 101.6869),
            CivilDate::fromYmd(2025, 3, 1),
            $this->app->make(CalculationParametersFactory::class)->from(),
        );

        // The concrete service is final (governance rule); Mockery can only
        // double a final class as a partial mock of an existing instance.
        PrayerTimes::swap(Mockery::mock($this->app->make(PrayerTimesService::class))->makePartial());
        PrayerTimes::shouldReceive('prayerTimes')->once()->andReturn($schedule);

        self::assertSame($schedule, PrayerTimes::prayerTimes());
    }

    public function test_crescent_facade_is_mockable(): void
    {
        Crescent::swap(Mockery::mock($this->app->make(MoonService::class))->makePartial());
        $geometry = $this->app->make(MoonService::class)->crescentGeometry();

        Crescent::shouldReceive('crescentGeometry')->once()->andReturn($geometry);

        self::assertSame($geometry, Crescent::crescentGeometry());
    }

    public function test_hijri_facade_uses_the_service_key(): void
    {
        self::assertSame(HijriService::class, (new \ReflectionMethod(Hijri::class, 'getFacadeAccessor'))->invoke(null));
    }

    public function test_prayer_times_facade_delegates_timetable_calls(): void
    {
        $coordinates = Coordinates::fromDegrees(48.8566, 2.3522);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'egyptian']);
        $service = $this->app->make(PrayerTimesService::class);
        $expected = $service->timetable(2025, 3, $coordinates, $parameters, 'host-calculator');
        $double = Mockery::mock($service)->makePartial();
        $double->shouldReceive('timetable')
            ->once()
            ->with(2025, 3, $coordinates, $parameters, 'host-calculator')
            ->andReturn($expected);
        PrayerTimes::swap($double);

        self::assertSame($expected, PrayerTimes::timetable(2025, 3, $coordinates, $parameters, 'host-calculator'));
    }

    public function test_aggregate_facade_delegates_sunnah_calls(): void
    {
        $coordinates = Coordinates::fromDegrees(48.8566, 2.3522);
        $date = CivilDate::fromYmd(2025, 6, 15);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'egyptian']);
        $zone = new \DateTimeZone('Europe/Paris');
        $manager = $this->app->make(AlFalaqService::class);
        $expected = $manager->sunnah($coordinates, $date, $parameters, $zone);
        $double = Mockery::mock($manager)->makePartial();
        $double->shouldReceive('sunnah')
            ->once()
            ->with($coordinates, $date, $parameters, $zone)
            ->andReturn($expected);
        AlFalaq::swap($double);

        self::assertSame($expected, AlFalaq::sunnah($coordinates, $date, $parameters, $zone));
    }

    public function test_facades_declare_m2_methods_for_ide_completion(): void
    {
        foreach ([AlFalaq::class, PrayerTimes::class] as $facade) {
            $docblock = (new \ReflectionClass($facade))->getDocComment();

            self::assertIsString($docblock);

            foreach (['timetable', 'timetableWithMetadata', 'nextPrayer', 'sunnah'] as $method) {
                self::assertStringContainsString('@method static ', $docblock);
                self::assertStringContainsString($method.'(', $docblock);
            }
        }
    }

    public function test_aggregate_facade_uses_the_contract_key(): void
    {
        self::assertSame(AlFalaqService::class, (new \ReflectionMethod(AlFalaq::class, 'getFacadeAccessor'))->invoke(null));
    }
}
