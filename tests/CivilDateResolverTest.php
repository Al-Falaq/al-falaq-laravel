<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Contracts\Clock;
use AlFalaq\Laravel\Services\CivilDateResolver;
use AlFalaq\Laravel\Tests\Doubles\SpyClock;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\DataProvider;

final class CivilDateResolverTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        SpyClock::$calls = 0;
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

    public function test_null_date_uses_the_supplied_zone_over_the_config_zone(): void
    {
        Date::setTestNow('2025-03-01 20:30:00');

        $resolved = $this->app->make(CivilDateResolver::class)->resolve(
            null,
            new \DateTimeZone('Pacific/Pago_Pago'),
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

    /**
     * @return array<string, array{string}>
     */
    public static function relativeDates(): array
    {
        return [
            'empty' => [''],
            'today' => ['today'],
            'tomorrow' => ['tomorrow'],
            'yesterday' => ['yesterday'],
            'now' => ['now'],
            'noon' => ['noon'],
            'midnight' => ['midnight'],
            'time only' => ['12:30'],
            'relative offset' => ['+1 day'],
            'weekday' => ['next monday'],
            'null byte' => ["2025-03-01\0"],
            'prefixed absolute date' => ['x2025-03-01'],
            'suffixed absolute date' => ['2025-03-01x'],
            'anchored relative offset' => ['2025-03-01 +1 day'],
        ];
    }

    #[DataProvider('relativeDates')]
    public function test_relative_dates_are_rejected_without_reading_the_system_clock(string $date): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.date');

        $this->app->make(CivilDateResolver::class)->resolve($date);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rolledOverDates(): array
    {
        return [
            'february' => ['2025-02-30'],
            'april' => ['2025-04-31'],
            'not zero padded' => ['2025-2-30'],
            'surrounding whitespace' => [' 2025-02-30 '],
            'textual month' => ['February 30 2025'],
        ];
    }

    #[DataProvider('rolledOverDates')]
    public function test_absolute_dates_do_not_roll_over(string $date): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.date');

        $this->app->make(CivilDateResolver::class)->resolve($date);
    }

    public function test_valid_leap_day_is_accepted(): void
    {
        $resolved = $this->app->make(CivilDateResolver::class)
            ->resolve('2024-02-29', new \DateTimeZone('UTC'));

        self::assertSame('2024-02-29', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_surrounding_whitespace_on_a_valid_date_is_trimmed(): void
    {
        $resolved = $this->app->make(CivilDateResolver::class)
            ->resolve(' 2025-03-01 ', new \DateTimeZone('UTC'));

        self::assertSame('2025-03-01', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_core_validation_exception_propagates_unchanged(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('supported range is 1900–2100');

        $this->app->make(CivilDateResolver::class)->resolve('1850-01-01', new \DateTimeZone('UTC'));
    }

    public function test_relative_dates_are_rejected_without_reading_the_clock(): void
    {
        SpyClock::$calls = 0;
        $this->app->instance(Clock::class, new SpyClock);
        $resolver = $this->app->make(CivilDateResolver::class);

        try {
            $resolver->resolve('tomorrow');
            self::fail('Expected a ValidationException.');
        } catch (ValidationException) {
            self::assertSame(0, SpyClock::$calls);
        }
    }

    public function test_string_with_offset_does_not_read_configured_timezone(): void
    {
        $this->app['config']->set('alfalaq.timezone', 'Mars/Olympus');

        $resolved = $this->app->make(CivilDateResolver::class)
            ->resolve('2025-03-01T00:30:00+08:00');

        self::assertSame('2025-03-01', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_exception_messages_do_not_echo_control_characters(): void
    {
        try {
            $this->app->make(CivilDateResolver::class)->resolve("2025-03-01\nFAKE ENTRY");
            self::fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            self::assertStringNotContainsString("\n", $exception->getMessage());
        }
    }

    public function test_invalid_config_timezone_does_not_break_an_explicit_instant(): void
    {
        $this->app['config']->set('alfalaq.timezone', 'Mars/Olympus');
        $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('UTC'));

        $resolved = $this->app->make(CivilDateResolver::class)->resolve($instant);

        self::assertSame('2025-03-01', $resolved->toUtcMidnight()->format('Y-m-d'));
    }

    public function test_invalid_string_throws_validation_exception_naming_the_key(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.date');

        $this->app->make(CivilDateResolver::class)->resolve('not-a-date');
    }
}
