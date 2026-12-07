<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Services\CivilDateResolver;
use Illuminate\Support\Facades\Date;

final class CivilDateResolverTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_civil_date_is_used_verbatim(): void
    {
        $date = CivilDate::fromYmd(2025, 3, 1);

        self::assertSame($date, $this->app->make(CivilDateResolver::class)->resolve($date));
    }

    public function test_datetime_interface_reads_the_instants_own_zone(): void
    {
        // 20:30 UTC is 04:30 the next day in Kuala Lumpur. The resolver must
        // read 2025-03-01 from the instant's own zone, not from $zone.
        $instant = new \DateTimeImmutable('2025-03-01 20:30:00', new \DateTimeZone('UTC'));
        $resolved = $this->app->make(CivilDateResolver::class)->resolve(
            $instant,
            new \DateTimeZone('Asia/Kuala_Lumpur'),
        );

        self::assertSame('2025-03-01', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_string_is_parsed_in_the_supplied_zone(): void
    {
        $resolved = $this->app->make(CivilDateResolver::class)->resolve(
            '2025-03-01 00:30:00',
            new \DateTimeZone('Asia/Kuala_Lumpur'),
        );

        self::assertSame('2025-03-01', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_null_date_resolves_today_in_the_configured_zone(): void
    {
        // 20:30 UTC is already 04:30 the next day in Asia/Kuala_Lumpur.
        Date::setTestNow('2025-03-01 20:30:00');

        $resolved = $this->app->make(CivilDateResolver::class)->resolve(null);

        self::assertSame('2025-03-02', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_invalid_string_throws_validation_exception_naming_the_key(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.date');

        $this->app->make(CivilDateResolver::class)->resolve('not-a-date');
    }
}
