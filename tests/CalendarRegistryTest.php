<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Hijri\Strategies\MabimsCalendar;
use AlFalaq\AlFalaq\Hijri\Strategies\TabularCalendar;
use AlFalaq\AlFalaq\Hijri\Strategies\UmmAlQuraCalendar;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\Laravel\Services\CalendarRegistry;
use PHPUnit\Framework\Attributes\DataProvider;

final class CalendarRegistryTest extends TestCase
{
    /**
     * @return array<string, array{string, class-string, string}>
     */
    public static function supportedKeys(): array
    {
        return [
            'tabular' => ['tabular', TabularCalendar::class, 'tabular'],
            'uqu' => ['uqu', UmmAlQuraCalendar::class, 'uqu'],
            'mabims MY' => ['mabims:MY', MabimsCalendar::class, 'mabims'],
            'mabims id lowercase' => ['mabims:id', MabimsCalendar::class, 'mabims'],
            'mabims sg mixed case' => ['mabims:Sg', MabimsCalendar::class, 'mabims'],
            'mabims bn' => ['mabims:BN', MabimsCalendar::class, 'mabims'],
        ];
    }

    /**
     * @param  class-string  $expectedClass
     */
    #[DataProvider('supportedKeys')]
    public function test_supported_keys_resolve_to_core_calendars(string $key, string $expectedClass, string $expectedName): void
    {
        $calendar = $this->app->make(CalendarRegistry::class)->resolve($key);

        self::assertInstanceOf($expectedClass, $calendar);
        self::assertSame($expectedName, $calendar->name());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidKeys(): array
    {
        return [
            'unknown authority' => ['ummalqura'],
            'bad country' => ['mabims:XX'],
            'empty country' => ['mabims:'],
            'uppercase prefix' => ['MABIMS:MY'],
        ];
    }

    #[DataProvider('invalidKeys')]
    public function test_unknown_keys_throw_a_validation_exception_naming_the_key(string $key): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.calendar');

        $this->app->make(CalendarRegistry::class)->resolve($key);
    }

    public function test_exception_messages_do_not_echo_control_characters(): void
    {
        try {
            $this->app->make(CalendarRegistry::class)->resolve("mabims:MY\nFAKE ENTRY");
            self::fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            self::assertStringContainsString('alfalaq.calendar', $exception->getMessage());
            self::assertStringNotContainsString("\n", $exception->getMessage());
        }
    }

    /**
     * @return array<string, array{string, MabimsCountry}>
     */
    public static function mabimsCountries(): array
    {
        return [
            'lowercase MY' => ['mabims:my', MabimsCountry::MY],
            'lowercase ID' => ['mabims:id', MabimsCountry::ID],
            'mixed-case SG' => ['mabims:Sg', MabimsCountry::SG],
            'uppercase BN' => ['mabims:BN', MabimsCountry::BN],
        ];
    }

    #[DataProvider('mabimsCountries')]
    public function test_mabims_key_selects_the_matching_country_table(string $key, MabimsCountry $expected): void
    {
        $calendar = $this->app->make(CalendarRegistry::class)->resolve($key);

        self::assertInstanceOf(MabimsCalendar::class, $calendar);
        self::assertSame($expected, $calendar->country());
    }
}
