<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\AlFalaqServiceProvider;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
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
        return [SpyClockProvider::class, AlFalaqServiceProvider::class];
    }

    protected function tearDown(): void
    {
        SpyClock::$calls = 0;
        parent::tearDown();
    }

    public function test_no_clock_read_happens_during_boot_or_service_construction(): void
    {
        SpyClock::$calls = 0;

        $this->app->make(Clock::class);
        $this->app->make(CalculationParametersFactory::class);
        $this->app->make(CoordinatesFactory::class);

        self::assertSame(0, SpyClock::$calls);
    }
}
