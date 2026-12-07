<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\Contracts\Clock;
use Illuminate\Support\Facades\Date;

final class ClockTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_laravel_clock_returns_an_immutable_zero_offset_utc_instant(): void
    {
        Date::setTestNow('2025-03-01 12:34:56');

        $now = $this->app->make(Clock::class)->nowUtc();

        self::assertInstanceOf(\DateTimeImmutable::class, $now);
        self::assertSame('2025-03-01 12:34:56', $now->format('Y-m-d H:i:s'));
        self::assertSame(0, $now->getOffset());
    }
}
