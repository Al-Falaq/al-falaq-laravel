<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\AlFalaqServiceProvider;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use AlFalaq\Laravel\Services\CalendarRegistry;
use AlFalaq\Laravel\Services\CivilDateResolver;
use AlFalaq\Laravel\Services\HijriService;
use AlFalaq\Laravel\Services\MoonService;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;
use AlFalaq\Laravel\Tests\Doubles\SpyClock;
use AlFalaq\Laravel\Tests\Doubles\SpyClockProvider;
use Illuminate\Foundation\Application;

final class ClockSpyTest extends TestCase
{
    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [AlFalaqServiceProvider::class, SpyClockProvider::class];
    }

    protected function setUp(): void
    {
        SpyClock::$calls = 0;
        parent::setUp();
    }

    protected function tearDown(): void
    {
        SpyClock::$calls = 0;
        parent::tearDown();
    }

    public function test_no_clock_read_happens_during_boot_or_service_construction(): void
    {
        self::assertInstanceOf(SpyClock::class, $this->app->make(Clock::class));

        $this->app->make(CalculationParametersFactory::class);
        $this->app->make(CoordinatesFactory::class);
        $this->app->make(CalendarRegistry::class);
        $this->app->make(CivilDateResolver::class);
        $this->app->make(PrayerTimesService::class);
        $this->app->make(QiblaService::class);
        $this->app->make(MoonService::class);
        $this->app->make(HijriService::class);
        $this->app->make(AlFalaqService::class);

        self::assertSame(0, SpyClock::$calls);
    }

    public function test_omitted_date_reads_the_clock_exactly_once(): void
    {
        $this->app->make(CivilDateResolver::class)->resolve(null);

        self::assertSame(1, SpyClock::$calls);
    }

    public function test_crescent_with_explicit_date_never_reads_the_clock(): void
    {
        $this->app->make(MoonService::class)->crescentGeometry(date: CivilDate::fromYmd(2025, 3, 1));

        self::assertSame(0, SpyClock::$calls);
    }

    public function test_crescent_with_omitted_date_reads_the_clock_exactly_once(): void
    {
        $this->app->make(MoonService::class)->crescentGeometry();

        self::assertSame(1, SpyClock::$calls);
    }

    public function test_hijri_conversion_never_reads_the_clock(): void
    {
        $this->app->make(HijriService::class)->hijri('2025-03-01 12:00:00');

        self::assertSame(0, SpyClock::$calls);
    }

    public function test_next_prayer_with_explicit_now_never_reads_the_clock(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $today = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
        $tomorrow = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 2));

        $service->nextPrayer($today, $tomorrow, new \DateTimeImmutable('2025-03-01 10:00:00', new \DateTimeZone('UTC')));

        self::assertSame(0, SpyClock::$calls);
    }

    public function test_next_prayer_with_omitted_now_reads_the_clock_exactly_once(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $today = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
        $tomorrow = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 2));

        $service->nextPrayer($today, $tomorrow);

        self::assertSame(1, SpyClock::$calls);
    }
}
